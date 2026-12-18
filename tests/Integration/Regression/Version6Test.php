<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\DataFlow\Exception\CursorExhaustedException;
use KaririCode\DataFlow\Exception\PipelineAlreadyRunningException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Integration\CircuitBreakerBridge;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Tests\Fixture\AttemptsRetryPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ADR-019: DataFlow under the ecosystem's retry predicate
 * (kariricode/async-primitives RetryConfiguration::isTransient()).
 */
final class Version6Test extends TestCase
{
    #[Test]
    public function anOpenCircuitReachesTheRetryPolicyAsTheBreakersRuntimeFailure(): void
    {
        $policy = new AttemptsRetryPolicy(maxAttempts: 2);
        $result = DataFlow::pipeline()
            ->from(new ArraySource([['a' => 1]]))
            ->pipe(new CircuitBreakerBridge(new MapStage(static fn(array $p): array => $p), self::openBreaker()))
            ->withRetry($policy)
            ->into(new ArraySink())
            ->run();

        self::assertCount(2, $policy->seen, 'retried once, as a transient failure');
        self::assertInstanceOf(CallNotPermittedException::class, $policy->seen[0]);
        self::assertInstanceOf(Runtime::class, $policy->seen[0]);
        self::assertSame(45, $policy->seen[0]->retryAfterSeconds, 'the hint reaches the policy');
        self::assertSame(1, $result->deadLetterCount);
    }

    #[Test]
    public function validationFailuresAreNeverRetried(): void
    {
        $policy = new AttemptsRetryPolicy(maxAttempts: 5);
        $invalid = new class implements Stage {
            public function process(DataRecord $record): StageResult
            {
                throw InvalidRecordException::violations('rules', $record->index(), ['email is required']);
            }

            public function name(): string
            {
                return 'rules';
            }
        };

        DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))->pipe($invalid)->withRetry($policy)->into(new ArraySink())->run();

        self::assertCount(1, $policy->seen, 'a Validation-family failure fails the same way again');
    }

    #[Test]
    public function stateGuardsBelongToTheConfigurationFamily(): void
    {
        foreach ([PipelineAlreadyRunningException::named('p'), CursorExhaustedException::currentCalled('s'), SinkNotOpenException::named('k')] as $guard) {
            self::assertInstanceOf(Configuration::class, $guard);
            self::assertNotInstanceOf(Runtime::class, $guard);
            self::assertFalse((new AttemptsRetryPolicy())->shouldRetry($guard, 1), $guard::class);
        }
    }

    private static function openBreaker(): CircuitBreaker
    {
        return new class implements CircuitBreaker {
            public function isOpen(): bool
            {
                return true;
            }

            public function execute(callable $operation): mixed
            {
                throw new class ('circuit open') extends \RuntimeException implements CallNotPermittedException {
                    public ?int $retryAfterSeconds {
                        get => 45;
                    }
                };
            }
        };
    }
}
