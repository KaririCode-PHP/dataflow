<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Counts the number of records in a group (field-agnostic).
 *
 * Used as the default aggregation in GroupByStage::by().
 * Increments on every accumulate() call regardless of value.
 *
 * Preconditions: none; every record of the group is counted.
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): each group
 * cycle resets cleanly via reset() before accumulation.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Count;
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\GroupByStage;
 *
 * $stage = GroupByStage::byWith(['country'], [Count::as('customers')]);
 * $stage->process(new ImmutableRecord(0, ['country' => 'BR']));
 * $stage->process(new ImmutableRecord(1, ['country' => 'BR']));
 *
 * assert($stage->finalize()[0]->payload() === ['country' => 'BR', 'customers' => 2]);
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Count implements Aggregation
{
    private int $count = 0;

    public function __construct(private readonly string $field = 'count') {}

    public static function as(string $field): self
    {
        return new self($field);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        ++$this->count;
    }

    #[\Override]
    public function result(): mixed
    {
        return $this->count;
    }

    #[\Override]
    public function reset(): void
    {
        $this->count = 0;
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->field;
    }

    #[\Override]
    public function sourceField(): ?string
    {
        return null;
    }
}
