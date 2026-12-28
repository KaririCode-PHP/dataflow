<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Resilience;

use KaririCode\DataFlow\Contract\DataRecord;

/**
 * Bounded in-memory queue of dead-lettered records for one run.
 *
 * CAPACITY MODEL
 * --------------
 * At most $capacity records are retained; beyond that, records are counted
 * but not stored, so memory stays bounded while count() still reports the
 * true total (ADR-004). A capacity of 0 keeps only the counter. For
 * durable storage route dead letters to a sink via
 * BranchSink::validInvalid() (ADR-010).
 *
 * Preconditions: capacity >= 0; records beyond it are counted, not retained.
 *
 * Thread-safety: mutable; the executor creates one queue per run.
 *
 * Side effects: push() keeps records in memory up to the capacity and counts
 * the rest.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Resilience\DeadLetterQueue;
 *
 * $queue = new DeadLetterQueue(capacity: 1);
 * $record = new ImmutableRecord(0, ['id' => null]);
 * $queue->push($record->withDeadLetter('id is required'));
 * $queue->push($record->withDeadLetter('id is required'));
 *
 * assert($queue->count() === 2 && $queue->droppedCount() === 1);
 * assert(array_keys($queue->groupByReason()) === ['id is required']);
 * ```
 *
 * References: Enterprise Integration Patterns, Dead Letter Channel.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/DeadLetterChannel.html
 * @since 4.0.0
 *
 * @api
 */
final class DeadLetterQueue
{
    /** @var list<DataRecord> */
    private array $records = [];
    private int $total = 0;

    public function __construct(
        private readonly int $capacity = 10_000,
    ) {}

    public function push(DataRecord $record): void
    {
        ++$this->total;

        if (count($this->records) < $this->capacity) {
            $this->records[] = $record;
        }
    }

    /** @return list<DataRecord> Retained records (at most the capacity). */
    public function all(): array
    {
        return $this->records;
    }

    /** Total dead-lettered records, including those not retained. */
    public function count(): int
    {
        return $this->total;
    }

    public function retainedCount(): int
    {
        return count($this->records);
    }

    public function droppedCount(): int
    {
        return $this->total - count($this->records);
    }

    public function isFull(): bool
    {
        return count($this->records) >= $this->capacity;
    }

    public function isEmpty(): bool
    {
        return $this->total === 0;
    }

    /**
     * Group retained dead-letter records by reason for triage.
     *
     * @return array<string, list<DataRecord>>
     */
    public function groupByReason(): array
    {
        $grouped = [];

        foreach ($this->records as $record) {
            $grouped[$record->deadLetterReason() ?? 'unknown'][] = $record;
        }

        return $grouped;
    }
}
