<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Exception\SourceConfigurationException;

/**
 * How RateLimiterBridge spends quota: key, cost per record and waiting budget.
 *
 * The quota itself (limit, window, algorithm) belongs to the limiter
 * instance, not to this policy (kariricode/contract 2.10.0 semantics).
 *
 * Preconditions: cost >= 1 and maxWaitSeconds >= 0 (DF_5123).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 *    new ThrottlePolicy(key: 'api:crm', cost: 1, maxWaitSeconds: 30)
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class ThrottlePolicy
{
    public function __construct(
        public string $key = 'dataflow:source',
        public int $cost = 1,
        public bool $waitOnThrottle = true,
        public int $maxWaitSeconds = 60,
    ) {
        if ($cost < 1 || $maxWaitSeconds < 0) {
            throw SourceConfigurationException::invalidConfiguration('throttle', 'cost must be >= 1 and maxWaitSeconds >= 0');
        }
    }
}
