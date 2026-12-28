<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Sums numeric values of a field across all records in a group.
 *
 * Null and non-numeric values are skipped (numeric strings count).
 * Returns int when every accumulated value was integral, float
 * otherwise. An empty group sums to 0 (SQL SUM would return NULL).
 *
 * Preconditions: only numeric values are summed; anything else is ignored;
 * integer overflow promotes the sum to float.
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): reset() restores
 * zero state cleanly between groups.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Sum;
 *
 * $total = Sum::ofAs('salary', 'total_payroll');
 * foreach ([5000, '6500', 'n/a'] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === 11500);   // non-numeric values are ignored
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Sum implements Aggregation
{
    private float|int $sum = 0;

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "sum_{$field}");
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        if (!is_numeric($value)) {
            return;
        }

        $number    = self::number($value);
        $this->sum = is_int($this->sum) && is_int($number) ? $this->sum + $number : (float) $this->sum + (float) $number;
    }

    #[\Override]
    public function result(): mixed
    {
        return $this->sum;
    }

    #[\Override]
    public function reset(): void
    {
        $this->sum = 0;
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "sum_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }

    /** Numeric strings keep PHP's own reading: "10" is an int, "1.5" and "1e3" are floats. */
    private static function number(int|float|string $value): int|float
    {
        if (!is_string($value)) {
            return $value;
        }

        $int = filter_var($value, \FILTER_VALIDATE_INT);

        return is_int($int) ? $int : (float) $value;
    }
}
