<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;

/**
 * How a run recovers: stage retries, dead-letter retention and checkpoints.
 *
 * Any kariricode/contract RetryPolicy is accepted; the executor does the
 * waiting, the policy only decides (contract 2.10.0 semantics).
 *
 * Preconditions: deadLetterCapacity >= 0 (DF_5104).
 *
 * Thread-safety: immutable; the Checkpoint it references is file-backed
 * (one writer per checkpoint name).
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\PipelineSettings;
 * use KaririCode\DataFlow\Configuration\RecoveryPolicy;
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\ValidateStage;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $recovery = new RecoveryPolicy(deadLetterCapacity: 1);
 * $requireId = new ValidateStage(static fn(array $order): bool => isset($order['id']));
 * $orders = new ArraySource([['id' => null], ['id' => null]]);
 * $settings = new PipelineSettings(recovery: $recovery);
 *
 * $result = DataFlow::run(new PipelineDefinition($orders, [$requireId], new NullSink(), $settings));
 *
 * assert($result->deadLetterCount === 2);
 * assert($result->deadLetterOverflow() === 1);
 * ```
 *
 * References: SPEC-001 §13 (resilience); ADR-014.
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class RecoveryPolicy
{
    public function __construct(
        public ?RetryPolicy $retry = null,
        public int $deadLetterCapacity = 10_000,
        public ?Checkpoint $checkpoint = null,
    ) {
        if ($deadLetterCapacity < 0) {
            throw PipelineConfigurationException::deadLetterCapacityNegative('recovery');
        }
    }
}
