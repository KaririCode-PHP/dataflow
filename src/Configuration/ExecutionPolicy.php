<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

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
 *    new ExecutionPolicy(PipelineMode::MicroBatch, batchSize: 1_000, flushIntervalMs: 500)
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
            throw PipelineConfigurationException::invalidBatchSize($batchSize);
        }

        if ($flushIntervalMs < 1) {
            throw PipelineConfigurationException::invalidConfiguration('execution', "flush interval must be >= 1 ms, got {$flushIntervalMs}");
        }
    }
}
