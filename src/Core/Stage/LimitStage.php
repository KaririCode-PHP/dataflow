<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;

/**
 * Halts the pipeline after emitting at most N records.
 *
 * Records up to the limit are passed through unchanged (Continue).
 * The (limit+1)-th record returns Stop, which causes BatchPipeline to
 * flush the sink and terminate immediately without processing remaining source records.
 *
 * Preconditions: limit >= 1 (DF_5112).
 *
 * Thread-safety: holds per-run state that the executor clears with reset()
 * before each run; one run at a time per instance.
 *
 * Side effects: counts the records of the current run; reset() clears the
 * count.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\LimitStage;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $sink = new ArraySink();
 *
 * $result = DataFlow::pipeline()
 *     ->from(new ArraySource([1, 2, 3, 4]))
 *     ->pipe(new LimitStage(2))
 *     ->into($sink)
 *     ->run();
 *
 * assert($sink->payloads() === [1, 2] && $result->wasStoppedEarly());
 * ```
 *
 * References: SPEC-001 §9 (stages).
 *
 * @since 4.1.0
 *
 * @api
 */
final class LimitStage implements StatefulStage
{
    private int $count = 0;

    public function __construct(
        private readonly int    $limit,
        private readonly string $stageName = 'limit',
    ) {
        if ($limit < 1) {
            throw StageConfigurationException::limitBelowOne($stageName);
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        ++$this->count;

        if ($this->count > $this->limit) {
            return StageResult::stop($record, "limit of {$this->limit} records reached");
        }

        return StageResult::continue($record);
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }

    #[\Override]
    public function reset(): void
    {
        $this->count = 0;
    }
}
