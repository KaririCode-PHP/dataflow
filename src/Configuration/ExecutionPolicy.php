<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Exception\InvalidBatchSizeException;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;

/**
 * How records move through a run: flush cadence, batch size and failure policy.
 *
 * Preconditions: batchSize >= 1 (DF_5102); flushIntervalMs >= 1 (DF_5104,
 * used by MicroBatch only).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\ExecutionPolicy;
 * use KaririCode\DataFlow\Configuration\PipelineSettings;
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\ErrorPolicy;
 * use KaririCode\DataFlow\Enum\PipelineMode;
 *
 * $policy = new ExecutionPolicy(batchSize: 1_000, errorPolicy: ErrorPolicy::Fail);
 * $settings = new PipelineSettings(execution: $policy);
 * $sink = new ArraySink();
 *
 * $orders = new ArraySource([['id' => 1], ['id' => 2]]);
 * $result = DataFlow::run(new PipelineDefinition($orders, [], $sink, $settings));
 *
 * assert($result->writtenCount === 2);
 * assert($policy->mode === PipelineMode::Batch);
 * ```
 *
 * References: SPEC-001 §4 (settings) and §6 (execution modes).
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class ExecutionPolicy
{
    public function __construct(
        public PipelineMode $mode = PipelineMode::Batch,
        public int $batchSize = 500,
        public ErrorPolicy $errorPolicy = ErrorPolicy::DeadLetter,
        public int $flushIntervalMs = 1_000,
    ) {
        if ($batchSize < 1) {
            throw InvalidBatchSizeException::belowOne($batchSize);
        }

        if ($flushIntervalMs < 1) {
            throw PipelineConfigurationException::flushIntervalBelowOne('execution');
        }
    }
}
