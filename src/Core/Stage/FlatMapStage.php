<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\StageValidationException;

/**
 * Expand one record into zero or more records.
 *
 * The expander receives the payload and returns an iterable of payloads;
 * each becomes a record that inherits the parent's index and tags.
 * Returning an empty iterable filters the record out. Returning a
 * non-iterable raises StageException, routed by the pipeline ErrorPolicy.
 *
 * EXECUTION
 * ---------
 * Only expand() is meaningful. process() cannot represent N outputs, so it
 * throws instead of silently truncating to the first record; for the same
 * reason decorating bridges refuse to wrap an ExpandingStage.
 *
 * Preconditions: the callable returns an iterable of payloads.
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
 *    new FlatMapStage(fn(array $order): array => $order['items'])
 *
 * References: Enterprise Integration Patterns, Splitter.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/Sequencer.html
 * @since 4.1.0
 *
 * @api
 */
final class FlatMapStage implements ExpandingStage
{
    /** @var \Closure(mixed): mixed */
    private readonly \Closure $expander;

    /** @param callable(mixed): iterable<mixed> $expander */
    public function __construct(
        callable $expander,
        private readonly string $stageName = 'flat-map',
    ) {
        $this->expander = $expander(...);
    }

    /** @throws StageException always; use expand() */
    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        throw StageConfigurationException::invalidConfiguration(
            $this->stageName,
            'FlatMapStage emits N records per input and must be driven through expand() '
            . '(BatchPipeline does this); process() would drop records',
        );
    }

    /** @return list<DataRecord> */
    #[\Override]
    public function expand(DataRecord $record): array
    {
        $payloads = ($this->expander)($record->payload());

        if (!is_iterable($payloads)) {
            throw StageValidationException::recordInvalid(
                stageName: $this->stageName,
                recordIndex: $record->index(),
                reason: 'expander must return an iterable, got ' . get_debug_type($payloads),
            );
        }

        $records = [];
        foreach ($payloads as $payload) {
            $records[] = new ImmutableRecord(index: $record->index(), payload: $payload, tags: $record->tags());
        }

        return $records;
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
