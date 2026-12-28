<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Contract\Aggregation;
use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Hash aggregation: groups records by key fields and aggregates each group.
 *
 * STREAMING AGGREGATION
 * ---------------------
 * Records are not buffered. process() folds each record into the
 * accumulators of its group (clones of the Aggregation prototypes, one
 * set per group), so memory is O(groups), not O(records) — the strategy
 * of SQL hash aggregation. finalize() emits one record per group, in the
 * order each group was first seen.
 *
 * Output payload: the group key fields followed by one field per
 * aggregation (Aggregation::outputField()). Output names must not collide
 * with key fields or with each other (validated at construction).
 * A record whose payload is not an array raises StageException, routed by
 * the pipeline ErrorPolicy.
 *
 * Preconditions: aggregations are prototypes: they are cloned per group, never
 * mutated.
 *
 * Thread-safety: holds per-run state that the executor clears with reset()
 * before each run; one run at a time per instance.
 *
 * Side effects: keeps the groups in memory until finalize(); reset() clears
 * them.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Aggregation\Count;
 * use KaririCode\DataFlow\Core\Aggregation\Sum;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\GroupByStage;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $sink = new ArraySink();
 * $salaries = [['dept' => 'it', 'salary' => 100], ['dept' => 'it', 'salary' => 50]];
 *
 * DataFlow::pipeline()
 *     ->from(new ArraySource($salaries))
 *     ->pipe(GroupByStage::byWith(['dept'], [Sum::ofAs('salary', 'total'), new Count()]))
 *     ->into($sink)
 *     ->run();
 *
 * assert($sink->payloads() === [['dept' => 'it', 'total' => 150, 'count' => 2]]);
 * ```
 *
 * References: Enterprise Integration Patterns, Aggregator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Aggregator.html
 * @since 4.1.0
 *
 * @api
 */
final class GroupByStage implements BufferingStage
{
    /** @var array<string, array{keys: array<string, mixed>, accumulators: list<Aggregation>}> */
    private array $groups = [];

    /**
     * @param list<string>      $groupKeys
     * @param list<Aggregation> $aggregations  Prototypes; cloned per group, never mutated.
     */
    public function __construct(
        private readonly array  $groupKeys,
        private readonly array  $aggregations = [],
        private readonly string $stageName    = 'group-by',
    ) {
        if ($groupKeys === [] || !array_all($groupKeys, static fn(mixed $k): bool => is_string($k) && $k !== '')) {
            throw StageConfigurationException::noGroupKey($stageName);
        }

        if (!array_all($aggregations, static fn(mixed $a): bool => $a instanceof Aggregation)) {
            throw StageConfigurationException::aggregationNotAnAggregation($stageName);
        }

        $outputs = array_map(static fn(Aggregation $a): string => $a->outputField(), $aggregations);
        $clashes = array_unique([
            ...array_intersect($outputs, $groupKeys),
            ...array_diff_assoc($outputs, array_unique($outputs)),
        ]);

        if ($clashes !== []) {
            throw StageConfigurationException::aggregationOutputsCollide($stageName, array_values(array_map(strval(...), $clashes)));
        }
    }

    // ── Factory helpers ──────────────────────────────────────────────────

    /** Group by fields with a record count in the 'count' output field. */
    public static function by(string ...$fields): self
    {
        return new self(array_values($fields), [new Count('count')]);
    }

    /**
     * Group by fields with explicit aggregations.
     *
     * @param list<string>      $fields
     * @param list<Aggregation> $aggregations
     */
    public static function byWith(array $fields, array $aggregations): self
    {
        return new self($fields, $aggregations);
    }

    // ── Stage ────────────────────────────────────────────────────────────

    /**
     * Fold the record into its group; returns Skip because output is only
     * produced by finalize().
     */
    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            throw InvalidRecordException::payloadNotAnArray(stageName: $this->stageName, recordIndex: $record->index(), payload: $payload);
        }

        $keys = [];
        foreach ($this->groupKeys as $field) {
            $keys[$field] = $payload[$field] ?? null;
        }

        $bucket = serialize($keys);

        if (!isset($this->groups[$bucket])) {
            $accumulators = [];
            foreach ($this->aggregations as $prototype) {
                $accumulator = clone $prototype;
                $accumulator->reset();
                $accumulators[] = $accumulator;
            }

            $this->groups[$bucket] = ['keys' => $keys, 'accumulators' => $accumulators];
        }

        foreach ($this->groups[$bucket]['accumulators'] as $accumulator) {
            $field = $accumulator->sourceField();
            $accumulator->accumulate($field === null ? $payload : ($payload[$field] ?? null));
        }

        return StageResult::skip($record, 'folded into group-by aggregation');
    }

    /** @return list<DataRecord> */
    #[\Override]
    public function finalize(): array
    {
        $output = [];
        $index  = 0;

        foreach ($this->groups as $group) {
            $payload = $group['keys'];

            foreach ($group['accumulators'] as $accumulator) {
                $payload[$accumulator->outputField()] = $accumulator->result();
            }

            $output[] = new ImmutableRecord(index: $index++, payload: $payload, tags: ['grouped']);
        }

        $this->groups = [];

        return $output;
    }

    #[\Override]
    public function reset(): void
    {
        $this->groups = [];
    }

    /** Number of distinct groups currently held. */
    #[\Override]
    public function bufferSize(): int
    {
        return count($this->groups);
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
