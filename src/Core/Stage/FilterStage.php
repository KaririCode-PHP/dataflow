<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Filter records using a predicate closure.
 *
 * Records for which the predicate returns false are dropped with
 * StageOutcome::Skip (not sent to sink, not dead-lettered).
 *
 * USAGE
 * -----
 *   $stage = new FilterStage(
 *       name: 'active-only',
 *       predicate: fn(mixed $payload): bool => ($payload['status'] ?? '') === 'active',
 *   );
 *
 * Preconditions: the predicate is pure; rejected records are skipped, not
 * dead-lettered.
 *
 * Thread-safety: no mutable state of its own; reusable across runs. With a
 * RetryPolicy the callable may run again for the same record, so it should be
 * side-effect free.
 *
 * Side effects: none of its own; the callable's side effects apply.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 *    DataFlow::pipeline()
 *    ->pipe(new FilterStage(fn($p) => !empty($p['email'])))
 *    ->run();
 *
 * References: Enterprise Integration Patterns, Message Filter.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Filter.html
 * @since 4.0.0
 *
 * @api
 */
final class FilterStage implements Stage
{
    /** @var \Closure(mixed): mixed */
    private readonly \Closure $predicate;

    /** @param callable(mixed): mixed $predicate */
    public function __construct(
        callable $predicate,
        private readonly string $stageName = 'filter',
    ) {
        $this->predicate = \Closure::fromCallable($predicate);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $keep = ($this->predicate)($record->payload());

        return $keep
            ? StageResult::continue($record)
            : StageResult::skip($record, 'filtered by predicate');
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
