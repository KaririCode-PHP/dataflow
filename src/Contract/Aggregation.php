<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Contract for aggregation functions applied within a GroupByStage.
 *
 * PROTOTYPE SEMANTICS
 * -------------------
 * The instance handed to GroupByStage is a prototype: the stage clones
 * it once per group and calls reset() on the clone, so the caller's
 * instance is never mutated and one instance can be reused across
 * stages. Implementations MUST therefore keep only value state
 * (scalars/arrays) so that a shallow clone is independent.
 *
 * NULL SEMANTICS
 * --------------
 * Field aggregations follow SQL: null (including a missing field) is
 * ignored by Sum, Avg, Min, Max and Collect. Count counts records.
 *
 * Preconditions: reset() returns the accumulator to its initial state.
 *
 * Thread-safety: implementations are mutable accumulators; GroupByStage clones
 * a prototype per group.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Contract\Aggregation;
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\GroupByStage;
 *
 * final class OrderValues implements Aggregation
 * {
 *     private int $cents = 0;
 *     public function accumulate(mixed $value): void { $this->cents += (int) $value; }
 *     public function result(): mixed { return $this->cents; }
 *     public function reset(): void { $this->cents = 0; }
 *     public function outputField(): string { return 'total_cents'; }
 *     public function sourceField(): ?string { return 'cents'; }
 * }
 *
 * $stage = GroupByStage::byWith(['customer'], [new OrderValues()]);
 * $stage->process(new ImmutableRecord(0, ['customer' => 'Ana', 'cents' => 990]));
 * $stage->process(new ImmutableRecord(1, ['customer' => 'Ana', 'cents' => 10]));
 *
 * assert($stage->finalize()[0]->payload() === ['customer' => 'Ana', 'total_cents' => 1000]);
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
interface Aggregation
{
    /** Called once per record in the group with the field value. */
    public function accumulate(mixed $value): void;

    /** Returns the final aggregated result after all records have been processed. */
    public function result(): mixed;

    /** Reset state for a new group (called between groups). */
    public function reset(): void;

    /** Output field name in the aggregated record. */
    public function outputField(): string;

    /**
     * Source field name in the input record payload.
     * Return null for field-agnostic aggregations (e.g. Count).
     */
    public function sourceField(): ?string;
}
