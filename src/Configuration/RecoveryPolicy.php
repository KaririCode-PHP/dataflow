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
 *    new RecoveryPolicy(BackoffRetryPolicy::default(), deadLetterCapacity: 50_000) // kariricode/async-primitives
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
            throw PipelineConfigurationException::invalidConfiguration('recovery', "dead-letter capacity must be >= 0, got {$deadLetterCapacity}");
        }
    }
}
