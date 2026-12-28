<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Aggregation;

use KaririCode\DataFlow\Contract\Aggregation;

/**
 * Collects all values of a field across a group into an array.
 *
 * Nulls (including missing fields) are skipped, like Spark collect_list.
 * uniqueOf() keeps the first occurrence of each value, compared
 * type-aware via serialize() (1 and '1' are distinct; arrays supported).
 * Returns a list in first-seen order.
 *
 * Preconditions: none; values are collected in arrival order, and unique
 * mode keeps the first occurrence.
 *
 * Thread-safety: mutable accumulator; GroupByStage clones the prototype per
 * group, so a configured instance is never mutated.
 *
 * Side effects: accumulate() updates the aggregation's own accumulator;
 * reset() clears it.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): reset() empties
 * the collection cleanly between groups.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Collect;
 *
 * $total = Collect::uniqueOf('tag');
 * foreach (['vip', 'new', 'vip', null] as $value) {
 *     $total->accumulate($value);
 * }
 *
 * assert($total->result() === ['vip', 'new']);
 * assert($total->outputField() === 'unique_tag');
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class Collect implements Aggregation
{
    /** @var list<mixed> */
    private array $values = [];

    /** @var array<string, true> serialize()-keyed membership for unique mode */
    private array $seen = [];

    public function __construct(
        private readonly string $sourceField,
        private readonly string $outputField = '',
        private readonly bool   $unique      = false,
    ) {}

    public static function of(string $field): self
    {
        return new self($field, "all_{$field}");
    }

    public static function uniqueOf(string $field): self
    {
        return new self(sourceField: $field, outputField: "unique_{$field}", unique: true);
    }

    public static function ofAs(string $field, string $as): self
    {
        return new self($field, $as);
    }

    #[\Override]
    public function accumulate(mixed $value): void
    {
        if ($value === null) {
            return; // collect_list/collect_set semantics: nulls are skipped
        }

        if ($this->unique) {
            $key = serialize($value); // type-aware: 1 and '1' are distinct
            if (isset($this->seen[$key])) {
                return;
            }
            $this->seen[$key] = true;
        }

        $this->values[] = $value;
    }

    /** @return list<mixed> Values in first-seen order. */
    #[\Override]
    public function result(): mixed
    {
        return $this->values;
    }

    #[\Override]
    public function reset(): void
    {
        $this->values = [];
        $this->seen   = [];
    }

    #[\Override]
    public function outputField(): string
    {
        return $this->outputField ?: "all_{$this->sourceField}";
    }

    #[\Override]
    public function sourceField(): string
    {
        return $this->sourceField;
    }
}
