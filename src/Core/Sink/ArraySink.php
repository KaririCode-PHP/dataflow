<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Contract\CheckpointAwareSink;
use KaririCode\DataFlow\Contract\DataRecord;

/**
 * In-memory sink that collects records into an array.
 *
 * Used in tests, fan-out pipelines, and micro-batch accumulation.
 *
 * Preconditions: none; records are held in memory, so the run must fit in
 * it.
 *
 * Thread-safety: accumulates records in memory and clears them in open(), but
 * not when a run resumes from a checkpoint; one run at a time per instance.
 *
 * Side effects: keeps the written records in memory.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $sink = new ArraySink();
 *
 * DataFlow::pipeline()->from(new ArraySource([['id' => 1], ['id' => 2]]))->into($sink)->run();
 *
 * assert($sink->payloads() === [['id' => 1], ['id' => 2]]);
 * assert($sink->writtenCount() === 2);
 * ```
 *
 * References: SPEC-001 §12 (sinks).
 *
 * @since 4.0.0
 *
 * @api
 */
final class ArraySink implements CheckpointAwareSink
{
    /** @var list<DataRecord> */
    private array $records = [];
    private int $written = 0;

    #[\Override]
    public function open(): void
    {
        $this->records = [];
        $this->written = 0;
    }

    #[\Override]
    public function position(): array
    {
        return [];
    }

    /** Always: a new process has no records of the earlier run, and never had them. */
    #[\Override]
    public function canResume(array $position): bool
    {
        return true;
    }

    /** Keeps the records that this instance took in the interrupted run. */
    #[\Override]
    public function resume(array $position): void {}

    #[\Override]
    public function restart(array $position): void
    {
        $this->open();
    }

    #[\Override]
    public function write(DataRecord $record): void
    {
        $this->records[] = $record;
    }

    #[\Override]
    public function flush(): void
    {
        $this->written = count($this->records);
    }

    #[\Override]
    public function writtenCount(): int
    {
        return $this->written;
    }

    /** Performs the final flush, like every file sink, so counts are exact after a run. */
    #[\Override]
    public function close(): void
    {
        $this->flush();
    }

    #[\Override]
    public function name(): string
    {
        return 'array';
    }

    // ── Collection access ────────────────────────────────────────────────

    /** @return list<DataRecord> */
    public function records(): array
    {
        return $this->records;
    }

    /**
     * Extract all payloads as a plain array.
     *
     * @return list<mixed>
     */
    public function payloads(): array
    {
        return array_map(static fn(DataRecord $r): mixed => $r->payload(), $this->records);
    }
}
