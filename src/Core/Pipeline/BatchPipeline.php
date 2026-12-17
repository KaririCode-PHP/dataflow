<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Pipeline;

use KaririCode\DataFlow\Configuration\ExecutionPolicy;
use KaririCode\DataFlow\Configuration\Instrumentation;
use KaririCode\DataFlow\Configuration\RecoveryPolicy;
use KaririCode\DataFlow\Contract\BufferingStage;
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
use KaririCode\DataFlow\Exception\PipelineRuntimeException;
use KaririCode\DataFlow\Exception\PipelineValidationException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\StageRuntimeException;
use KaririCode\DataFlow\Exception\StageValidationException;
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
 * canX companion. Sources must yield stable indices for checkpoints.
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
 *    $result = (new BatchPipeline($definition))->run();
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
            throw PipelineConfigurationException::alreadyRunning($this->def->name());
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
        $start      = hrtime(true);
        $resumeFrom = $this->recovery->checkpoint?->resumeFrom() ?? -1;

        $this->beginRun();
        $run = $this->run;
        $this->notify(static fn(PipelineObserver $o) => $o->onStart($run));

        try {
            $this->consume($resumeFrom);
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
            outcome: new RunOutcome(deadLetterRecords: $this->deadLetters->all(), stoppedReason: $this->stoppedReason, resumedFromIndex: $resumeFrom),
        );
        $this->notify(static fn(PipelineObserver $o) => $o->onComplete($run, $result));

        return $result;
    }

    private function consume(int $resumeFrom): void
    {
        $this->def->source->open();
        $this->sourceOpen = true;
        $this->def->sink->open();
        $this->sinkOpen    = true;
        $this->lastFlushAt = hrtime(true);

        foreach ($this->def->source->cursor() as $record) {
            if ($record->index() <= $resumeFrom) {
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
            $this->reject(record: $record, reason: $record->deadLetterReason() ?? 'rejected by source', origin: 'source ' . $this->def->source->name());

            return;
        }

        $schema = $this->def->settings->schema;

        if ($schema !== null) {
            $validation = $schema->apply($record);

            if (!$validation->isValid()) {
                $this->reject(record: $record, reason: $validation->reason(), origin: 'schema');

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
                    e: StageValidationException::recordInvalid(stageName: $stage->name(), recordIndex: $record->index(), reason: 'expand() must return DataRecord instances'),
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
            throw StageRuntimeException::processingFailed(stageName: $stage->name(), recordIndex: $record->index(), cause: $e);
        }
    }

    private function applyPolicy(StageException $e, DataRecord $record, Stage $stage): void
    {
        match ($this->execution->errorPolicy) {
            ErrorPolicy::Fail       => throw PipelineRuntimeException::stageFailed($stage->name(), $e),
            ErrorPolicy::Skip       => ++$this->skipped,
            ErrorPolicy::DeadLetter => $this->deadLetter($record->withDeadLetter($e->getMessage())),
        };
    }

    private function reject(DataRecord $record, string $reason, string $origin): void
    {
        match ($this->execution->errorPolicy) {
            ErrorPolicy::Fail       => throw PipelineValidationException::recordRejected(origin: $origin, recordIndex: $record->index(), reason: $reason),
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
            $this->recovery->checkpoint?->save($this->lastSourceIndex);
            $this->reportProgress(final: false);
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
