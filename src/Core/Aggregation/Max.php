<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Finds the maximum value of a field across all records in a group.
 *
 * Null values (including missing fields) are ignored, as in SQL.
 * Uses PHP's native comparison semantics (>). Returns null when no
 * values were accumulated. Supports any comparable type: int, float, string.
 *
 * Preconditions: values must be comparable with PHP's <=> (numbers with
 * numbers, strings with strings); null is ignored (SQL semantics).
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): reset() restores
 * null baseline cleanly between groups.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Max;
 *
 * $total = Max::of('price');
 * foreach ([990, null, 1500] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === 1500);
 * assert($total->outputField() === 'max_price');
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Max implements Aggregation
{
    private mixed $max = null;

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "max_{$field}");
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        if ($value === null) {
            return; // SQL semantics: MAX ignores NULL
        }

        if ($this->max === null || $value > $this->max) {
            $this->max = $value;
        }
    }

    #[\Override]
    public function result(): mixed
    {
        return $this->max;
    }

    #[\Override]
    public function reset(): void
    {
        $this->max = null;
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "max_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }
}
