<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Marker interface for stages that expand one record into zero or more records.
 *
 * BatchPipeline detects ExpandingStage implementations and uses expand()
 * instead of process(), collecting all output records and passing them
 * independently to subsequent stages.
 *
 * A FlatMapStage returning an empty array effectively filters the record.
 *
 * Preconditions: expand() returns a list of DataRecord; anything else is
 * DF_5111.
 *
 * Thread-safety: as for Stage: one run at a time, never concurrently.
 *
 * Side effects: implementations should have none; expand() returns new
 * records.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\FlatMapStage;
 *
 * $lines = new FlatMapStage(static fn(array $order): array => $order['items']);
 * $order = new ImmutableRecord(7, ['items' => [['sku' => 'A-1'], ['sku' => 'B-2']]]);
 *
 * $records = $lines->expand($order);
 *
 * assert(count($records) === 2 && $records[1]->payload() === ['sku' => 'B-2']);
 * assert($records[1]->index() === 7);
 * ```
 *
 * References: Enterprise Integration Patterns, Splitter.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Sequencer.html
 * @since 4.1.0
 *
 * @api
 */
interface ExpandingStage extends Stage
{
    /**
     * Expand one input record into zero or more output records.
     *
     * @return DataRecord[] Zero or more records to pass downstream.
     */
    public function expand(DataRecord $record): array;
}
