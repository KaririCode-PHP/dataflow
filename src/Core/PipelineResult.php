<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\ValueObject\RecordCounts;
use KaririCode\DataFlow\ValueObject\RunOutcome;
use KaririCode\DataFlow\ValueObject\TraceId;

/**
 * Immutable summary of one pipeline run.
 *
 * COUNTER SEMANTICS
 * -----------------
 * - processedCount   source records consumed in this run (records skipped
 *                    because a checkpoint resumed past them are excluded)
 * - writtenCount     records emitted to the sink by the main path; may be
 *                    larger (FlatMap) or smaller (Filter, GroupBy) than
 *                    processedCount
 * - skippedCount     records dropped by a Skip outcome or Skip policy
 * - deadLetterCount  records dead-lettered, including those dropped after
 *                    the in-memory queue reached its capacity
 *
 * Preconditions: none; built by the executor at the end of a successful run.
 *
 * Thread-safety: immutable; safe to share between runs and workers.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\PipelineResult;
 * use KaririCode\DataFlow\ValueObject\RecordCounts;
 * use KaririCode\DataFlow\ValueObject\TraceId;
 *
 * $result = new PipelineResult(
 *     traceId: TraceId::generate(),
 *     counts: new RecordCounts(processed: 1000, written: 990, deadLettered: 10),
 *     elapsedSeconds: 2.0,
 * );
 *
 * assert($result->successRate() === 0.99 && $result->throughput() === 500.0);
 * assert(str_contains($result->summary(), 'processed=1000 written=990 skipped=0 dead-letter=10'));
 * ```
 *
 * References: SPEC-001 §4 (value objects and settings).
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class PipelineResult
{
    public int $processedCount;
    public int $writtenCount;
    public int $skippedCount;
    public int $deadLetterCount;

    /** @var list<DataRecord> */
    public array $deadLetterRecords;
    public ?string $stoppedReason;
    public int $resumedFromIndex;

    public function __construct(
        public TraceId $traceId,
        RecordCounts $counts,
        public float $elapsedSeconds,
        RunOutcome $outcome = new RunOutcome(),
    ) {
        $this->processedCount    = $counts->processed;
        $this->writtenCount      = $counts->written;
        $this->skippedCount      = $counts->skipped;
        $this->deadLetterCount   = $counts->deadLettered;
        $this->deadLetterRecords = $outcome->deadLetterRecords;
        $this->stoppedReason     = $outcome->stoppedReason;
        $this->resumedFromIndex  = $outcome->resumedFromIndex;
    }

    public function wasStoppedEarly(): bool
    {
        return $this->stoppedReason !== null;
    }

    public function wasResumed(): bool
    {
        return $this->resumedFromIndex >= 0;
    }

    /** Dead-lettered records not retained because the queue was full. */
    public function deadLetterOverflow(): int
    {
        return max(0, $this->deadLetterCount - count($this->deadLetterRecords));
    }

    /**
     * Fraction of processed records that were not dead-lettered.
     *
     * Filtering, skipping and aggregation are not failures, so they do not
     * lower the rate. A run with no processed records reports 1.0.
     */
    public function successRate(): float
    {
        if ($this->processedCount === 0) {
            return 1.0;
        }

        return max(0.0, 1.0 - (float) $this->deadLetterCount / (float) $this->processedCount);
    }

    /** Source records per second; 0.0 when the elapsed time is not measurable. */
    public function throughput(): float
    {
        if ($this->elapsedSeconds <= 0.0) {
            return 0.0;
        }

        return (float) $this->processedCount / $this->elapsedSeconds;
    }

    public function summary(): string
    {
        return sprintf(
            'trace=%s processed=%d written=%d skipped=%d dead-letter=%d elapsed=%.3fs throughput=%.0f rec/s',
            $this->traceId->value,
            $this->processedCount,
            $this->writtenCount,
            $this->skippedCount,
            $this->deadLetterCount,
            $this->elapsedSeconds,
            $this->throughput(),
        );
    }
}
