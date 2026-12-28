<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Captures the first value of a field encountered in a group.
 *
 * After the first accumulate() call, subsequent calls are no-ops.
 * Returns null when no values were accumulated (empty group).
 *
 * Preconditions: none; the first value seen is kept, null included.
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): reset() clears
 * the seen flag and captured value cleanly between groups.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\First;
 *
 * $total = First::of('ordered_at');
 * foreach (['2026-03-01', '2026-03-09'] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === '2026-03-01');
 * assert($total->outputField() === 'first_ordered_at');
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class First implements Aggregation
{
    private mixed $value = null;
    private bool  $seen  = false;

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "first_{$field}");
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        if (!$this->seen) {
            $this->value = $value;
            $this->seen  = true;
        }
    }

    #[\Override]
    public function result(): mixed
    {
        return $this->value;
    }

    #[\Override]
    public function reset(): void
    {
        $this->value = null;
        $this->seen  = false;
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "first_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }
}
