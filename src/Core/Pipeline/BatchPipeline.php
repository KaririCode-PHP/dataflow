<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Pipeline;

use KaririCode\DataFlow\Core\FailureDetail;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Exception\PipelineAlreadyRunningException;
use KaririCode\DataFlow\Configuration\ExecutionPolicy;
use KaririCode\DataFlow\Configuration\Instrumentation;
use KaririCode\DataFlow\Configuration\RecoveryPolicy;
use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\CheckpointAwareSink;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\DeadLetterRoutingSink;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Contract\Pipeline;
use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\Contract\RunAware;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\RecordRejectedException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Core\Resilience\DeadLetterQueue;
use KaririCode\DataFlow\ValueObject\RecordCounts;
use KaririCode\DataFlow\ValueObject\RunOutcome;

/**
 * Synchronous executor of a PipelineDefinition: one source, a stage chain, one sink.
 *
 * Each run gets a RunContext (W3C trace id), a fresh dead-letter queue and
 * reset stateful stages. Stage failures are wrapped into StageException
 * inside the retried call and routed by the ErrorPolicy; any kariricode/
 * contract RetryPolicy decides retries (it sees the original cause) while
 * the executor waits. PipelineException halts. Observers are fail-open.
 *
 * Preconditions: run() is not re-entrant (DF_5103); isRunning() is its
 * canX companion. Sources must yield stable indices for checkpoints. A
 * resumed run opens a sink of your own with open(), which must then keep
 * what the earlier run wrote.
 *
 * Thread-safety: holds per-run state; one run at a time per instance.
 * Share the PipelineDefinition, not a running pipeline.
 *
 * Side effects: opens, reads and closes the source; opens, writes, flushes
 * and closes the sink; writes and deletes the checkpoint file; sleeps
 * between retries; calls the observers and the progress callback.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow
 * Composition, Result-carrier form allowed at Level 1), P5 (Continuous
 * Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
 * use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\FilterStage;
 *
 * $sink = new ArraySink();
 * $definition = PipelineBuilder::create()
 *     ->from(new ArraySource([['cents' => 990], ['cents' => 0]]))
 *     ->pipe(new FilterStage(static fn(array $order): bool => $order['cents'] > 0))
 *     ->into($sink)
 *     ->build();
 *
 * $result = (new BatchPipeline($definition))->run();
 *
 * assert($result->processedCount === 2 && $result->writtenCount === 1);
 * assert($result->skippedCount === 1);
 * ```
 *
 * References: Apache Beam dead-letter pattern; Kafka Connect error handling.
 *
 * @see https://beam.apache.org/documentation/patterns/bigqueryio/
 * @since 4.0.0
 *
 * @api
 */
final class BatchPipeline implements Pipeline
{
    private bool $running = false;

    private readonly ExecutionPolicy $execution;
    private readonly RecoveryPolicy $recovery;
    private readonly Instrumentation $instrumentation;

    // ── Per-run state (initialised by beginRun) ──────────────────────────

    private RunContext $run;
    private DeadLetterQueue $deadLetters;
    private int $processed = 0;
    private int $written = 0;
    private int $skipped = 0;
    private bool $stopRequested = false;
    private ?string $stoppedReason = null;
    private int $lastSourceIndex = -1;
    private int $resumedFrom = -1;
    private int $lastFlushAt = 0;
    private int $lastReported = 0;
    private ?int $total = null;
    private bool $sourceOpen = false;
    private bool $sinkOpen = false;

    public function __construct(
        private readonly PipelineDefinition $def,
    ) {
        $this->execution       = $def->settings->execution;
        $this->recovery        = $def->settings->recovery;
        $this->instrumentation = $def->settings->instrumentation;
        $this->run             = RunContext::begin($def);
        $this->deadLetters     = new DeadLetterQueue($this->recovery->deadLetterCapacity);
    }

    #[\Override]
    public function definition(): PipelineDefinition
    {
        return $this->def;
    }

    #[\Override]
    public function isRunning(): bool
    {
        return $this->running;
    }

    #[\Override]
    public function run(): PipelineResult
    {
        if ($this->running) {
            throw PipelineAlreadyRunningException::named($this->def->name());
        }

        $this->running = true;

        try {
            return $this->execute();
        } finally {
            $this->running = false;
        }
    }

    // ── Run lifecycle ────────────────────────────────────────────────────

    private function execute(): PipelineResult
    {
        $start = hrtime(true);

        $this->beginRun();
        $run = $this->run;
        $this->notify(static fn(PipelineObserver $o) => $o->onStart($run));

        try {
            $this->consume();
            $this->finalizeBufferingStages();
            $this->reportProgress(final: true);
            $this->closeResources();
        } catch (\Throwable $e) {
            $this->closeResourcesQuietly();
            $last = $this->lastSourceIndex;
            $this->notify(static fn(PipelineObserver $o) => $o->onFailure(run: $run, error: $e, lastProcessedIndex: $last));

            throw $e;
        }

        $this->recovery->checkpoint?->reset();
        $result = new PipelineResult(
            traceId: $run->traceId,
            counts: new RecordCounts(processed: $this->processed, written: $this->written, skipped: $this->skipped, deadLettered: $this->deadLetters->count()),
            elapsedSeconds: (float) (hrtime(true) - $start) / 1_000_000_000.0,
            outcome: new RunOutcome(deadLetterRecords: $this->deadLetters->all(), stoppedReason: $this->stoppedReason, resumedFromIndex: $this->resumedFrom),
        );
        $this->notify(static fn(PipelineObserver $o) => $o->onComplete($run, $result));

        return $result;
    }

    private function consume(): void
    {
        $this->def->source->open();
        $this->sourceOpen = true;
        $this->resumedFrom = $this->openSink();
        $this->sinkOpen    = true;
        $this->markStart();
        $this->lastFlushAt = hrtime(true);

        foreach ($this->def->source->cursor() as $record) {
            if ($record->index() <= $this->resumedFrom) {
                continue;
            }

            ++$this->processed;
            $this->lastSourceIndex = $record->index();
            $this->processSourceRecord($record);

            if ($this->stopRequested) {
                break;
            }

            $this->afterSourceRecord();
        }
    }

    /**
     * A resumed run skips records whose output exists already, so the sink must still have it:
     * one that cannot continue it starts again, and so does the reading of the source.
     *
     * @return int the index of the last record to skip, or -1
     */
    private function openSink(): int
    {
        $sink     = $this->def->sink;
        $index    = $this->recovery->checkpoint?->resumeFrom() ?? -1;
        $position = $this->recovery->checkpoint?->position() ?? [];

        if (!$sink instanceof CheckpointAwareSink) {
            $sink->open();

            return $index;
        }

        if ($index >= 0 && $sink->canResume($position)) {
            $sink->resume($position);

            return $index;
        }

        $sink->restart($position);

        return -1;
    }

    /**
     * Records that this run opened its output, so that the next one knows a file it finds
     * there after a crash. A run shorter than one batch never needed a checkpoint, so a
     * directory that cannot be written stays the failure of the first real one.
     */
    private function markStart(): void
    {
        if ($this->resumedFrom >= 0 || !$this->def->sink instanceof CheckpointAwareSink) {
            return;
        }

        try {
            $this->saveCheckpoint();
        } catch (PipelineException|\JsonException) {
            // Reported by the first checkpoint of a whole batch.
        }
    }

    private function beginRun(): void
    {
        $this->run             = RunContext::begin($this->def);
        $this->deadLetters     = new DeadLetterQueue($this->recovery->deadLetterCapacity);
        $this->processed       = 0;
        $this->written         = 0;
        $this->skipped         = 0;
        $this->stopRequested   = false;
        $this->stoppedReason   = null;
        $this->lastSourceIndex = -1;
        $this->resumedFrom     = -1;
        $this->lastReported    = 0;
        $this->total           = null;
        $this->sourceOpen      = false;
        $this->sinkOpen        = false;

        foreach ($this->def->stages as $stage) {
            if ($stage instanceof StatefulStage) {
                $stage->reset();
            }

            if ($stage instanceof RunAware) {
                $stage->beginRun($this->run);
            }
        }
    }

    // ── Record flow ──────────────────────────────────────────────────────

    private function processSourceRecord(DataRecord $record): void
    {
        if ($record->isDeadLetter()) {
            $source = $this->def->source->name();
            $this->reject(
                record: $record,
                reason: $record->deadLetterReason() ?? 'rejected by source',
                failure: static fn(): RecordRejectedException => RecordRejectedException::bySource(sourceName: $source, recordIndex: $record->index(), deadLetterReason: $record->deadLetterReason()),
            );

            return;
        }

        $schema = $this->def->settings->schema;

        if ($schema !== null) {
            $validation = $schema->apply($record);

            if (!$validation->isValid()) {
                $this->reject(
                    record: $record,
                    reason: $validation->reason(),
                    failure: static fn(): RecordRejectedException => RecordRejectedException::bySchema($record->index(), $validation->fields()),
                );

                return;
            }

            $record = $validation->record;
        }

        foreach ($this->runChain(0, [$record]) as $out) {
            $this->emit($out);
        }
    }

    /**
     * Run $pending through stages[$from..]; returns the records to emit.
     *
     * @param  list<DataRecord> $pending
     * @return list<DataRecord>
     */
    private function runChain(int $from, array $pending): array
    {
        $stages = $this->def->stages;

        for ($i = $from, $n = count($stages); $i < $n && $pending !== []; ++$i) {
            $stage = $stages[$i];

            if ($stage instanceof BufferingStage) {
                $this->feedBuffer($stage, $pending);

                return [];
            }

            $pending = $stage instanceof ExpandingStage
                ? $this->runExpanding($stage, $pending)
                : $this->runStage($stage, $pending);
        }

        return $pending;
    }

    /**
     * @param  list<DataRecord> $pending
     * @return list<DataRecord>
     */
    private function runStage(Stage $stage, array $pending): array
    {
        $next = [];

        foreach ($pending as $record) {
            $result = $this->invoke($stage, $record);

            if ($result === null) {
                continue; // failure already routed by the ErrorPolicy
            }

            if ($result->outcome === StageOutcome::Stop) {
                // Drop this record and the rest of the batch; records
                // admitted before it continue downstream.
                $this->requestStop($result->reason ?? "stop directive from stage '{$stage->name()}'");
                break;
            }

            $this->route($result, $next);
        }

        return $next;
    }

    /** @param list<DataRecord> $next */
    private function route(StageResult $result, array &$next): void
    {
        match ($result->outcome) {
            StageOutcome::Continue   => $next[] = $result->record,
            StageOutcome::Skip       => ++$this->skipped,
            StageOutcome::DeadLetter => $this->deadLetter($result->record),
            StageOutcome::Stop       => null,
        };
    }

    /**
     * @param  list<DataRecord> $pending
     * @return list<DataRecord>
     */
    private function runExpanding(ExpandingStage $stage, array $pending): array
    {
        $next = [];

        foreach ($pending as $record) {
            try {
                $expanded = $this->attempt(operation: static fn(): array => $stage->expand($record), stage: $stage, record: $record);
            } catch (StageException $e) {
                $this->applyPolicy(e: $e, record: $record, stage: $stage);
                continue;
            }

            if (!array_all($expanded, static fn(mixed $out): bool => $out instanceof DataRecord)) {
                $this->applyPolicy(
                    e: InvalidRecordException::expansionNotRecords(stageName: $stage->name(), recordIndex: $record->index()),
                    record: $record,
                    stage: $stage,
                );
                continue;
            }

            foreach ($expanded as $out) {
                $next[] = $out;
            }
        }

        return $next;
    }

    /** @param list<DataRecord> $pending */
    private function feedBuffer(BufferingStage $stage, array $pending): void
    {
        foreach ($pending as $record) {
            $result = $this->invoke($stage, $record);

            if ($result?->outcome === StageOutcome::DeadLetter) {
                $this->deadLetter($result->record);
            }
        }
    }

    private function finalizeBufferingStages(): void
    {
        foreach ($this->def->stages as $position => $stage) {
            if ($stage instanceof BufferingStage) {
                $this->drainBuffer($stage, $position);
            }
        }
    }

    private function drainBuffer(BufferingStage $stage, int $position): void
    {
        // Each buffer emits in its own phase: an upstream Stop ended source
        // consumption, not the finalization of buffered work.
        $this->stopRequested = false;

        foreach ($stage->finalize() as $record) {
            foreach ($this->runChain($position + 1, [$record]) as $out) {
                $this->emit($out);
            }

            if ($this->stopRequested) {
                return;
            }
        }
    }

    // ── Failure routing ──────────────────────────────────────────────────

    /** Returns null when the failure was routed by the ErrorPolicy. */
    private function invoke(Stage $stage, DataRecord $record): ?StageResult
    {
        try {
            return $this->attempt(operation: static fn(): StageResult => $stage->process($record), stage: $stage, record: $record);
        } catch (StageException $e) {
            $this->applyPolicy(e: $e, record: $record, stage: $stage);

            return null;
        }
    }

    /**
     * Run a stage operation, retrying per the RetryPolicy. The policy sees
     * the original cause; the executor does the waiting (contract 2.10.0).
     *
     * @template T
     * @param  \Closure(): T $operation
     * @return T
     */
    private function attempt(\Closure $operation, Stage $stage, DataRecord $record): mixed
    {
        $retry = $this->recovery->retry;

        for ($attempt = 1; ; ++$attempt) {
            try {
                return self::guarded(operation: $operation, stage: $stage, record: $record);
            } catch (StageException $e) {
                $cause = $e->getPrevious() ?? $e;

                if ($retry === null || !$retry->shouldRetry($cause, $attempt)) {
                    throw $e;
                }

                $delayMs = $retry->delayMilliseconds($cause, $attempt);

                if ($delayMs > 0) {
                    usleep($delayMs * 1_000);
                }
            }
        }
    }

    /**
     * Foreign Throwables become StageException so the ErrorPolicy applies;
     * DataFlowException subclasses pass through unchanged.
     *
     * @template T
     * @param  \Closure(): T $operation
     * @return T
     */
    private static function guarded(\Closure $operation, Stage $stage, DataRecord $record): mixed
    {
        try {
            return $operation();
        } catch (DataFlowException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw StageProcessingFailedException::onRecord(stageName: $stage->name(), recordIndex: $record->index(), cause: $e);
        }
    }

    private function applyPolicy(StageException $e, DataRecord $record, Stage $stage): void
    {
        match ($this->execution->errorPolicy) {
            ErrorPolicy::Fail       => throw StageFailedException::halted($stage->name(), $e),
            ErrorPolicy::Skip       => ++$this->skipped,
            ErrorPolicy::DeadLetter => $this->deadLetter($record->withDeadLetter(FailureDetail::of($e))),
        };
    }

    /** @param \Closure(): RecordRejectedException $failure built only when the Fail policy throws it */
    private function reject(DataRecord $record, string $reason, \Closure $failure): void
    {
        match ($this->execution->errorPolicy) {
            ErrorPolicy::Fail       => throw $failure(),
            ErrorPolicy::Skip       => ++$this->skipped,
            ErrorPolicy::DeadLetter => $this->deadLetter($record->isDeadLetter() ? $record : $record->withDeadLetter($reason)),
        };
    }

    private function requestStop(string $reason): void
    {
        $this->stopRequested = true;
        $this->stoppedReason ??= $reason;
    }

    // ── Emission ─────────────────────────────────────────────────────────

    private function emit(DataRecord $record): void
    {
        $this->def->sink->write($record);
        ++$this->written;

        if ($this->execution->mode === PipelineMode::Stream) {
            $this->flushSink();
        }
    }

    private function deadLetter(DataRecord $record): void
    {
        $this->deadLetters->push($record);
        $sink = $this->def->sink;

        if (!$sink instanceof DeadLetterRoutingSink || !$sink->routesDeadLetters()) {
            return;
        }

        $sink->write($record);

        if ($this->execution->mode === PipelineMode::Stream) {
            $this->flushSink();
        }
    }

    private function afterSourceRecord(): void
    {
        $execution = $this->execution;
        $boundary  = $this->processed % $execution->batchSize === 0;
        $due       = match ($execution->mode) {
            PipelineMode::Stream     => false, // flushed on every write
            PipelineMode::Batch      => $boundary,
            PipelineMode::MicroBatch => $boundary
                || (hrtime(true) - $this->lastFlushAt) >= $execution->flushIntervalMs * 1_000_000,
        };

        if ($due) {
            $this->flushSink();
        }

        if ($boundary) {
            // Every mode has flushed at a boundary, so the checkpoint only
            // ever covers durably written output (at-least-once).
            $this->saveCheckpoint();
            $this->reportProgress(final: false);
        }
    }

    /** Nothing is saved while a sink ignores its records: there is no output to resume. */
    private function saveCheckpoint(): void
    {
        $checkpoint = $this->recovery->checkpoint;

        if ($checkpoint === null) {
            return;
        }

        $sink     = $this->def->sink;
        $position = $sink instanceof CheckpointAwareSink ? $sink->position() : [];

        if ($position !== null) {
            $checkpoint->saveWithPosition($this->lastSourceIndex, $position);
        }
    }

    private function flushSink(): void
    {
        $this->def->sink->flush();
        $this->lastFlushAt = hrtime(true);
    }

    private function reportProgress(bool $final): void
    {
        $callback  = $this->instrumentation->progress;
        $redundant = $final && ($this->processed === 0 || $this->processed === $this->lastReported);

        if ($callback === null || $redundant) {
            return;
        }

        $this->total ??= $this->def->source->count() ?? -1;
        $this->lastReported = $this->processed;
        $callback($this->processed, $this->total);
    }

    // ── Resources and observers ──────────────────────────────────────────

    private function closeResources(): void
    {
        if ($this->sourceOpen) {
            $this->sourceOpen = false;
            $this->def->source->close();
        }

        if ($this->sinkOpen) {
            $this->sinkOpen = false;
            $this->def->sink->close(); // final flush: failures abort the run
        }
    }

    private function closeResourcesQuietly(): void
    {
        try {
            $this->closeResources();
        } catch (\Throwable) {
            // The original failure is more informative; keep closing.
        }

        if (!$this->sinkOpen) {
            return;
        }

        $this->sinkOpen = false;

        try {
            $this->def->sink->close();
        } catch (\Throwable) {
            // Already failing; the sink's own error adds nothing.
        }
    }

    /** @param \Closure(PipelineObserver): void $call */
    private function notify(\Closure $call): void
    {
        foreach ($this->instrumentation->observers as $observer) {
            try {
                $call($observer);
            } catch (\Throwable) {
                // Fail-open: observability never changes a run's outcome.
            }
        }
    }
}
