<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Captures the last value of a field encountered in a group.
 *
 * Each accumulate() call overwrites the previous capture.
 * Returns null when no values were accumulated (empty group).
 *
 * Preconditions: none; the last value seen is kept, null included.
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): reset() clears
 * the captured value cleanly between groups.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Last;
 *
 * $total = Last::of('status');
 * foreach (['placed', 'paid', 'shipped'] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === 'shipped');
 * assert($total->outputField() === 'last_status');
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Last implements Aggregation
{
    private mixed $value = null;

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "last_{$field}");
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        $this->value = $value;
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
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "last_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }
}
