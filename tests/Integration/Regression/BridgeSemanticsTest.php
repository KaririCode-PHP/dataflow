<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\DataFlow\Configuration\ThrottlePolicy;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Event\PipelineCompleted;
use KaririCode\DataFlow\Event\PipelineStarted;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Integration\CircuitBreakerBridge;
use KaririCode\DataFlow\Integration\EventDispatcherObserver;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\ObservabilityBridge;
use KaririCode\DataFlow\Integration\PolicyRouter;
use KaririCode\DataFlow\Integration\RateLimiterBridge;
use KaririCode\DataFlow\Integration\SanitizerBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Tests\Fixture\RecordingDispatcher;
use KaririCode\DataFlow\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for integration bridge defects (4.2.0).
 */
#[CoversClass(ValidatorBridge::class)]
#[CoversClass(SanitizerBridge::class)]
#[CoversClass(PolicyRouter::class)]
#[CoversClass(CircuitBreakerBridge::class)]
#[CoversClass(RateLimiterBridge::class)]
#[CoversClass(EventDispatcherObserver::class)]
final class BridgeSemanticsTest extends TestCase
{
    private function record(mixed $payload): ImmutableRecord
    {
        return new ImmutableRecord(4, $payload);
    }

    #[Test]
    public function validatorBridgeUsesKariricodeValidatorApi(): void
    {
        $engine = new class {
            public function validate(array $data, array $rules): object
            {
                return new class {
                    public function isValid(): bool
                    {
                        return false;
                    }
                    /** @return list<string> */
                    public function failedFields(): array
                    {
                        return ['email'];
                    }
                    /** @return list<object> */
                    public function errorsFor(string $field): array
                    {
                        return [new class {
                            public string $message = 'must be a valid e-mail';
                        }];
                    }
                };
            }
        };

        $result = (new ValidatorBridge($engine, ['email' => ['email']]))->process($this->record(['email' => 'x']));

        self::assertSame(StageOutcome::DeadLetter, $result->outcome);
        self::assertStringContainsString('email: must be a valid e-mail', (string) $result->reason);
    }

    #[Group('fail-closed')]
    #[Test]
    public function validatorBridgeNeverBypassesNonArrayPayloads(): void
    {
        $engine = new class {
            public function validate(array $d, array $r): object
            {
                throw new \LogicException('unreachable');
            }
        };

        self::assertSame(StageOutcome::DeadLetter, (new ValidatorBridge($engine))->process($this->record('scalar'))->outcome);
    }

    #[Test]
    public function bridgeFailPolicyHaltsTheRun(): void
    {
        $engine = new class {
            public function sanitize(array $d, array $r): array
            {
                throw new \RuntimeException('engine down');
            }
        };

        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::StageFailed->value);

        DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))
            ->pipe(new SanitizerBridge($engine, [], ErrorPolicy::Fail))
            ->into(new ArraySink())->run();
    }

    #[Test]
    public function engineReturningPlainArrayNoLongerTriggersTypeError(): void
    {
        $engine = new class {
            public function sanitize(array $d, array $r): array
            {
                return ['a' => trim($d['a'])];
            }
        };

        self::assertSame(['a' => 'x'], (new SanitizerBridge($engine))->process($this->record(['a' => ' x ']))->record->payload());
    }

    #[Group('fail-closed')]
    #[Test]
    public function unrecognisedEngineResultIsAnErrorNotASilentNoOp(): void
    {
        $engine = new class {
            public function sanitize(array $d, array $r): object
            {
                return new \stdClass();
            }
        };

        $this->expectException(StageException::class);
        $this->expectExceptionCode(DfCode::StageMisconfigured->value);
        (new SanitizerBridge($engine))->process($this->record(['a' => 1]));
    }

    #[Test]
    public function circuitBreakerRejectionAndInnerFailuresFollowPipelinePolicy(): void
    {
        // An open breaker refuses the call itself (contract: CallNotPermittedException, Runtime family).
        $open = new class implements CircuitBreaker {
            public function isOpen(): bool
            {
                return true;
            }
            public function execute(callable $operation): mixed
            {
                throw new class ('circuit open') extends \RuntimeException implements CallNotPermittedException {
                    public ?int $retryAfterSeconds {
                        get => 30;
                    }
                };
            }
        };
        $closed = new class implements CircuitBreaker {
            public function isOpen(): bool
            {
                return false;
            }
            public function execute(callable $operation): mixed
            {
                return $operation();
            }
        };
        $failing = new MapStage(static fn(): never => throw new \RuntimeException('api 503'));

        $skip = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))
            ->pipe(new CircuitBreakerBridge(new MapStage(static fn(array $p): array => $p), $open))
            ->onError(ErrorPolicy::Skip)->into(new ArraySink())->run();
        self::assertSame(1, $skip->skippedCount);

        $this->expectException(PipelineException::class);
        DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))
            ->pipe(new CircuitBreakerBridge($failing, $closed))
            ->onError(ErrorPolicy::Fail)->into(new ArraySink())->run();
    }

    #[Test]
    public function decoratorsRefuseBufferingAndExpandingStages(): void
    {
        $logger = new RecordingLogger();

        foreach ([new FlatMapStage(static fn(): array => []), GroupByStage::by('k')] as $inner) {
            try {
                new LoggingBridge($logger, $inner);
                self::fail('decorating ' . $inner->name() . ' must be refused');
            } catch (StageException $e) {
                self::assertSame(DfCode::StageMisconfigured->value, $e->getCode());
            }
        }

        $this->expectException(StageException::class);
        new ObservabilityBridge(GroupByStage::by('k'));
    }

    #[Test]
    public function decoratorForwardsResetToStatefulInnerStage(): void
    {
        $meter = new class {
            public function increment(string $k): void {}
        };
        $sink  = new ArraySink();
        $def   = DataFlow::pipeline()->from(new ArraySource([['n' => 1], ['n' => 2], ['n' => 3]]))
            ->pipe(new ObservabilityBridge(new LimitStage(2), $meter))->into($sink)->build();

        DataFlow::run($def);
        DataFlow::run($def);

        self::assertCount(2, $sink->records(), 'second run must not start with an exhausted limit');
    }

    #[Group('fail-closed')]
    #[Test]
    public function rateLimiterWithoutWaitAbortsWithSourceException(): void
    {
        // Regression (4.2.0): a denied decision object was cast to true and admitted.
        $limiter = self::limiter(static fn(): bool => false, retryAfter: 5);

        $source = new RateLimiterBridge(new ArraySource([['a' => 1]]), $limiter, new ThrottlePolicy(waitOnThrottle: false));
        $source->open();

        $this->expectException(SourceException::class);
        $this->expectExceptionCode(DfCode::SourceReadError->value);
        iterator_to_array($source->cursor());
    }

    #[Test]
    public function rateLimiterWaitsUntilAllowed(): void
    {
        $calls   = 0;
        $limiter = self::limiter(static function () use (&$calls): bool {
            return ++$calls % 2 === 0;
        }, retryAfter: 1);

        $source = new RateLimiterBridge(new ArraySource([['a' => 1]]), $limiter, new ThrottlePolicy(maxWaitSeconds: 2));
        $source->open();

        self::assertCount(1, iterator_to_array($source->cursor()));
        self::assertSame(2, $calls);
    }

    #[Test]
    public function eventDispatcherObserverEmitsLifecycleEventsAutomatically(): void
    {
        $dispatcher = new RecordingDispatcher();

        DataFlow::pipeline()->named('evt')->from(new ArraySource([['a' => 1]]))
            ->observedBy(new EventDispatcherObserver($dispatcher))->into(new ArraySink())->run();

        self::assertInstanceOf(PipelineStarted::class, $dispatcher->events[0]);
        self::assertInstanceOf(PipelineCompleted::class, $dispatcher->events[1]);
        self::assertSame(1, $dispatcher->events[1]->result->processedCount);
    }

    /** A kariricode/contract RateLimiter whose decisions come from $allow. */
    private static function limiter(\Closure $allow, int $retryAfter): RateLimiter
    {
        return new class ($allow, $retryAfter) implements RateLimiter {
            public function __construct(private readonly \Closure $allow, private readonly int $retryAfter) {}

            public function attempt(string $key, int $cost = 1): RateLimitDecision
            {
                return $this->decision((bool) ($this->allow)());
            }

            public function peek(string $key): RateLimitDecision
            {
                return $this->decision(true);
            }

            public function reset(string $key): void {}

            private function decision(bool $allowed): RateLimitDecision
            {
                return new class ($allowed, $allowed ? 0 : $this->retryAfter) implements RateLimitDecision {
                    public function __construct(
                        public readonly bool $allowed,
                        public readonly int $retryAfter,
                        public readonly int $limit = 10,
                        public readonly int $remaining = 0,
                        public readonly int $resetAfter = 1,
                    ) {}
                };
            }
        };
    }
}
