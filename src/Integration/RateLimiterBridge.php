<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\DataFlow\Configuration\ThrottlePolicy;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;

/**
 * Throttles a source with a kariricode/contract RateLimiter.
 *
 * Before each record, attempt($key, $cost) is consulted. A denial consumes
 * nothing; with waitOnThrottle the bridge sleeps for the decision's
 * retryAfter (seconds, at least 1) and asks again, until allowed or until
 * maxWaitSeconds of waiting per record would be exceeded; then the run
 * aborts with DF_5121. Limiter exceptions (store down, invalid cost)
 * propagate: a failing limiter never admits records (fail closed).
 *
 * Preconditions: the limiter's capacity admits the configured cost.
 *
 * Thread-safety: no state of its own; quota state lives in the limiter
 * (shared across workers when store-backed).
 *
 * Side effects: attempt() consumes quota in the limiter's store; a denial
 * puts the process to sleep for retryAfter seconds.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism); Spec V4.3 §8.3 (fail closed).
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Resilience\RateLimitDecision;
 * use KaririCode\Contract\Resilience\RateLimiter;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Integration\RateLimiterBridge;
 *
 * $limiter = new class implements RateLimiter {
 *     public int $spent = 0;
 *     public function attempt(string $key, int $cost = 1): RateLimitDecision
 *     {
 *         $this->spent += $cost;
 *         return $this->peek($key);
 *     }
 *     public function peek(string $key): RateLimitDecision
 *     {
 *         return new class implements RateLimitDecision {
 *             public bool $allowed = true;
 *             public int $limit = 10;
 *             public int $remaining = 9;
 *             public int $retryAfter = 0;
 *             public int $resetAfter = 60;
 *         };
 *     }
 *     public function reset(string $key): void {}
 * };
 * $source = new RateLimiterBridge(new ArraySource([['id' => 1], ['id' => 2]]), $limiter);
 * DataFlow::pipeline()->from($source)->into(new NullSink())->run();
 *
 * assert($limiter->spent === 2);
 * ```
 *
 * References: kariricode/contract 2.10.0 Resilience\RateLimiter.
 *
 * @see https://www.ietf.org/archive/id/draft-ietf-httpapi-ratelimit-headers-09.html
 * @since 4.0.0
 *
 * @api
 */
final readonly class RateLimiterBridge implements Source
{
    public function __construct(
        private Source $inner,
        private RateLimiter $limiter,
        private ThrottlePolicy $policy = new ThrottlePolicy(),
    ) {}

    #[\Override]
    public function open(): void
    {
        $this->inner->open();
    }

    #[\Override]
    public function cursor(): DataCursor
    {
        return new DataCursor($this->generate());
    }

    #[\Override]
    public function count(): ?int
    {
        return $this->inner->count();
    }

    #[\Override]
    public function close(): void
    {
        $this->inner->close();
    }

    #[\Override]
    public function name(): string
    {
        return 'rate-limited:' . $this->inner->name();
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generate(): \Generator
    {
        foreach ($this->inner->cursor() as $record) {
            $this->acquire();

            yield $record;
        }
    }

    private function acquire(): void
    {
        $waited = 0;

        while (true) {
            $decision = $this->limiter->attempt($this->policy->key, $this->policy->cost);

            if ($decision->allowed) {
                return;
            }

            $retryAfter = max(1, $decision->retryAfter);

            if (!$this->policy->waitOnThrottle || $waited + $retryAfter > $this->policy->maxWaitSeconds) {
                throw SourceReadFailedException::rateLimitExceeded($this->name(), $waited);
            }

            sleep($retryAfter);
            $waited += $retryAfter;
        }
    }
}
