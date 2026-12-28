<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Contract for data sinks that receive processed records.
 *
 * A Sink receives DataRecord instances produced by the final pipeline stage
 * and writes them to a destination. Implementations buffer records and
 * flush in configurable batch sizes to amortise I/O cost.
 *
 * Built-in sink families:
 * - CSV / JSONL / XML flat files (CsvSink, JsonSink, XmlSink)
 * - Predicate routing (BranchSink)
 * - In-memory collection (ArraySink) and discard (NullSink)
 *
 * WRITE GUARANTEES
 * ----------------
 * - `write()` buffers; no I/O is guaranteed until `flush()`.
 * - `flush()` is called automatically by the pipeline runner at batch
 *   boundaries and on pipeline completion.
 * - On error, implementations MUST throw SinkException and MUST NOT
 *   silently drop records or fields.
 * - close() MUST be idempotent.
 * - In a pipeline with a checkpoint, open() of your own sink MUST keep what
 *   an earlier run wrote: a resumed run skips the records behind it.
 *
 * Preconditions: write() only between open() and close(); close() performs the
 * final flush and reports its failure.
 *
 * Thread-safety: used by one run at a time.
 *
 * Side effects: open() may create, truncate or append to the destination;
 * write() buffers or writes; flush() and close() write pending records;
 * close() releases resources.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Contract\DataRecord;
 * use KaririCode\DataFlow\Contract\Sink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $sink = new class implements Sink {
 *     public int $cents = 0;
 *     private int $written = 0;
 *     public function open(): void { $this->cents = $this->written = 0; }
 *     public function write(DataRecord $record): void
 *     {
 *         $this->cents += $record->payload()['cents'];
 *         ++$this->written;
 *     }
 *     public function flush(): void {}
 *     public function writtenCount(): int { return $this->written; }
 *     public function close(): void {}
 *     public function name(): string { return 'revenue'; }
 * };
 * $orders = new ArraySource([['cents' => 990], ['cents' => 10]]);
 * DataFlow::pipeline()->from($orders)->into($sink)->run();
 *
 * assert($sink->cents === 1000);
 * ```
 *
 * References: SPEC-001 §12 (sinks).
 *
 * @since 4.0.0
 *
 * @api
 */
interface Sink
{
    /**
     * Open the sink for writing.
     *
     * @throws \KaririCode\DataFlow\Exception\SinkException
     */
    public function open(): void;

    /**
     * Buffer a record for writing.
     *
     * @throws \KaririCode\DataFlow\Exception\SinkException
     */
    public function write(DataRecord $record): void;

    /**
     * Flush buffered records to the destination.
     *
     * @throws \KaririCode\DataFlow\Exception\SinkException
     */
    public function flush(): void;

    /**
     * Total records written and flushed so far.
     */
    public function writtenCount(): int;

    /**
     * Close the sink and release resources.
     */
    public function close(): void;

    /**
     * Human-readable identifier used in metrics and log messages.
     */
    public function name(): string;
}
