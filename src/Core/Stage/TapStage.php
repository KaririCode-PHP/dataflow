<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Execute a side effect on each record without transforming it.
 *
 * TapStage is the observability hook in the pipeline. Use it to log,
 * count, emit metrics, or checkpoint progress without altering the
 * data flow.
 *
 * CONTRACT
 * --------
 * The tap closure MUST NOT mutate the payload. It is called for its
 * side effects only; its return value is discarded. The original
 * record is always passed to the next stage unchanged.
 *
 * Preconditions: the callback is for side effects; its return value is
 * ignored and the record continues unchanged.
 *
 * Thread-safety: no mutable state of its own; reusable across runs. With a
 * RetryPolicy the callable may run again for the same record, so it should be
 * side-effect free.
 *
 * Side effects: runs the callback, which exists for its side effects; the
 * record is unchanged.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Contract\DataRecord;
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\TapStage;
 *
 * $audit = [];
 * $stage = new TapStage(static function (DataRecord $record) use (&$audit): void {
 *     $audit[] = $record->payload()['id'];
 * });
 *
 * $result = $stage->process(new ImmutableRecord(0, ['id' => 42]));
 *
 * assert($audit === [42] && $result->record->payload() === ['id' => 42]);
 * ```
 *
 * References: Enterprise Integration Patterns, Wire Tap.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/WireTap.html
 * @since 4.0.0
 *
 * @api
 */
final class TapStage implements Stage
{
    /** @var \Closure(DataRecord): mixed */
    private readonly \Closure $tap;

    /** @param callable(DataRecord): mixed $tap */
    public function __construct(
        callable $tap,
        private readonly string $stageName = 'tap',
    ) {
        $this->tap = \Closure::fromCallable($tap);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        ($this->tap)($record);

        return StageResult::continue($record);
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
