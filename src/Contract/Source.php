<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

use KaririCode\DataFlow\Core\DataCursor;

/**
 * Contract for data sources that feed pipelines.
 *
 * A Source provides a lazy DataCursor over its records. Implementations
 * must not load all records into memory upfront; they emit records
 * on-demand as the cursor is iterated.
 *
 * Built-in source families:
 * - CSV / JSONL / JSON / XML flat files
 * - In-memory arrays and generators
 * - HTTP paginated APIs
 * - Composition: MergeSource, CachedSource, RateLimiterBridge
 *
 * POISON RECORDS
 * --------------
 * A source that meets a malformed record (bad JSON line, CSV row with the
 * wrong column count) emits it already dead-lettered, with the raw data as
 * payload. The executor routes such records by the pipeline ErrorPolicy
 * without running any stage.
 *
 * Preconditions: cursor() is called after open(); record indices increase and
 * stay stable between runs, or checkpoints resume at the wrong record.
 *
 * Thread-safety: used by one run at a time; every cursor() starts a new pass.
 *
 * Side effects: open() acquires resources (files, sockets); iterating the
 * cursor reads them; close() releases them.
 *
 * ARFA 1.3 ALIGNMENT
 * ------------------
 * - P2 (Reactive Flow Composition): sources are composable pipe heads
 * - P4 (Protocol Agnosticism): implementations vary; contract does not
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Contract\Source;
 * use KaririCode\DataFlow\Core\DataCursor;
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $source = new class implements Source {
 *     public function open(): void {}
 *     public function cursor(): DataCursor
 *     {
 *         return new DataCursor((static fn() => yield new ImmutableRecord(0, ['id' => 41]))());
 *     }
 *     public function count(): ?int { return 1; }
 *     public function close(): void {}
 *     public function name(): string { return 'pending-orders'; }
 * };
 * $sink = new ArraySink();
 * DataFlow::pipeline()->from($source)->into($sink)->run();
 *
 * assert($sink->payloads() === [['id' => 41]]);
 * ```
 *
 * References: SPEC-001 §11 (sources); ADR-002.
 *
 * @since 4.0.0
 *
 * @api
 */
interface Source
{
    /**
     * Open the source and prepare for record emission.
     *
     * @throws \KaririCode\DataFlow\Exception\SourceException
     */
    public function open(): void;

    /**
     * Return a lazy cursor over the source's records.
     *
     * The cursor yields DataRecord instances with monotonically increasing
     * indices. Each call to cursor() restarts from the first record, and
     * indices MUST be stable across calls (checkpoint resumption relies
     * on them).
     */
    public function cursor(): DataCursor;

    /**
     * Estimated total records, or null if unknown (streaming sources).
     */
    public function count(): ?int;

    /**
     * Close the source and release its resources.
     */
    public function close(): void;

    /**
     * Human-readable identifier used in metrics and log messages.
     */
    public function name(): string;
}
