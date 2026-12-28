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
 * ```php
 * use KaririCode\Contract\Resilience\RateLimitDecision;
 * use KaririCode\Contract\Resilience\RateLimiter;
 * use KaririCode\DataFlow\Configuration\ThrottlePolicy;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Exception\SourceReadFailedException;
 * use KaririCode\DataFlow\Integration\RateLimiterBridge;
 *
 * $policy = new ThrottlePolicy(key: 'api:crm', waitOnThrottle: false);
 * $exhausted = new class implements RateLimiter {
 *     public function attempt(string $key, int $cost = 1): RateLimitDecision
 *     {
 *         return $this->peek($key);
 *     }
 *     public function peek(string $key): RateLimitDecision
 *     {
 *         return new class implements RateLimitDecision {
 *             public bool $allowed = false;
 *             public int $limit = 10;
 *             public int $remaining = 0;
 *             public int $retryAfter = 30;
 *             public int $resetAfter = 30;
 *         };
 *     }
 *     public function reset(string $key): void {}
 * };
 * $source = new RateLimiterBridge(new ArraySource([['id' => 1]]), $exhausted, $policy);
 * try {
 *     $source->cursor();
 * } catch (SourceReadFailedException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * ```
 *
 * References: SPEC-001 §13 (resilience); ADR-014.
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
            throw SourceConfigurationException::throttleOutOfRange();
        }
    }
}
