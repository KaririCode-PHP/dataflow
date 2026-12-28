<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Finds the minimum value of a field across all records in a group.
 *
 * Null values (including missing fields) are ignored, as in SQL.
 * Uses PHP's native comparison semantics (<). Returns null when no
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
 * use KaririCode\DataFlow\Core\Aggregation\Min;
 *
 * $total = Min::of('price');
 * foreach ([990, null, 1500] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === 990);
 * assert($total->outputField() === 'min_price');
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Min implements Aggregation
{
    private mixed $min = null;

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "min_{$field}");
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        if ($value === null) {
            return; // SQL semantics: MIN ignores NULL
        }

        if ($this->min === null || $value < $this->min) {
            $this->min = $value;
        }
    }

    #[\Override]
    public function result(): mixed
    {
        return $this->min;
    }

    #[\Override]
    public function reset(): void
    {
        $this->min = null;
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "min_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }
}
