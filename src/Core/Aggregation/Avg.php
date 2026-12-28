<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Computes the arithmetic mean of a numeric field across a group.
 *
 * Returns null when no numeric values were accumulated (empty group
 * or all non-numeric values). Non-numeric values are silently skipped.
 *
 * Preconditions: only numeric values (is_numeric) are averaged; anything
 * else, null included, is ignored.
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): reset() clears
 * both running total and count cleanly between groups.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Avg;
 *
 * $total = Avg::ofAs('score', 'avg_score');
 * foreach ([8, 10, null] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === 9.0);   // non-numeric values are not counted
 * assert($total->outputField() === 'avg_score');
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Avg implements Aggregation
{
    private float $total = 0.0;
    private int   $count = 0;

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "avg_{$field}");
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        if (is_numeric($value)) {
            $this->total += (float) $value;
            ++$this->count;
        }
    }

    #[\Override]
    public function result(): mixed
    {
        return $this->count > 0 ? $this->total / (float) $this->count : null;
    }

    #[\Override]
    public function reset(): void
    {
        $this->total = 0.0;
        $this->count = 0;
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "avg_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }
}
