<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Fixture;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Resilience\RetryPolicy;

/**
 * Test RetryPolicy: up to $maxAttempts calls, no delay, and the transient
 * predicate of kariricode/async-primitives' RetryConfiguration::isTransient():
 * retry anything outside the contract, or a Runtime-family failure.
 */
final class AttemptsRetryPolicy implements RetryPolicy
{
    /** @var list<\Throwable> */
    public array $seen = [];

    public function __construct(
        private readonly int $maxAttempts = 3,
    ) {}

    #[\Override]
    public function shouldRetry(\Throwable $error, int $attempt): bool
    {
        $this->seen[] = $error;

        return $attempt < $this->maxAttempts
            && (!$error instanceof ExceptionInterface || $error instanceof Runtime);
    }

    #[\Override]
    public function delayMilliseconds(\Throwable $error, int $attempt): int
    {
        return 0;
    }
}
