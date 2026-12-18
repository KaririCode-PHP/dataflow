<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Integration;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\DataFlow\Configuration\ThrottlePolicy;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\RunAware;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\RateLimiterBridge;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\SortStage;
use KaririCode\DataFlow\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Observable contract of the decorating bridges: what they log, forward and wait.
 */
final class DecoratorContractTest extends TestCase
{
    // ── LoggingBridge ────────────────────────────────────────────────────

    #[Test]
    public function everyOutcomeIsLoggedWithTheFullCorrelationContext(): void
    {
        $cases = [
            'skip'        => [StageResult::skip(...), 'info', 'stage.skipped', 'Skip'],
            'stop'        => [StageResult::stop(...), 'info', 'stage.stopped', 'Stop'],
            'dead-letter' => [StageResult::deadLetter(...), 'warning', 'stage.dead_letter', 'DeadLetter'],
        ];

        foreach ($cases as $label => [$factory, $level, $message, $outcome]) {
            $logger = self::logger();
            $bridge = new LoggingBridge($logger, self::stage(static fn(DataRecord $r): StageResult => $factory($r, '[DF_5111] detail')));
            $bridge->beginRun(self::runContext());
            $bridge->process(new ImmutableRecord(7, ['a' => 1]));

            self::assertCount(1, $logger->records, $label);
            [$gotLevel, $gotMessage, $context] = $logger->records[0];
            self::assertSame([$level, $message], [$gotLevel, $gotMessage], $label);
            self::assertSame(['trace_id', 'pipeline', 'stage', 'index', 'elapsed_us', 'outcome', 'reason_code'], array_keys($context), $label);
            self::assertSame(['logged', 'probe', 7, $outcome, 'DF_5111'], [$context['pipeline'], $context['stage'], $context['index'], $context['outcome'], $context['reason_code']], $label);
            self::assertGreaterThanOrEqual(0, $context['elapsed_us']);
            self::assertLessThan(10_000_000, $context['elapsed_us'], 'microseconds, not a timestamp');
        }
    }

    #[Test]
    public function continueIsSilentUnlessRequested(): void
    {
        $quiet = self::logger();
        (new LoggingBridge($quiet, new MapStage(static fn(array $p): array => $p)))->process(new ImmutableRecord(0, []));
        self::assertSame([], $quiet->records);

        $verbose = self::logger();
        (new LoggingBridge($verbose, new MapStage(static fn(array $p): array => $p), logContinue: true))->process(new ImmutableRecord(0, []));
        self::assertSame(['debug', 'stage.ok'], [$verbose->records[0][0], $verbose->records[0][1]]);
    }

    #[Test]
    public function exceptionsAreLoggedWithContextClassCodeAndKind(): void
    {
        $logger = self::logger();
        $bridge = new LoggingBridge($logger, self::stage(static fn(): never => throw InvalidRecordException::violations('probe', 3, ['bad'])));

        try {
            $bridge->process(new ImmutableRecord(3, []));
            self::fail('the exception must propagate unchanged');
        } catch (StageException $e) {
            self::assertSame(DfCode::RecordInvalid->value, $e->getCode());
        }

        [, $message, $context] = $logger->records[0];
        self::assertSame('stage.exception', $message);
        self::assertSame(['trace_id', 'pipeline', 'stage', 'index', 'elapsed_us', 'error_class', 'error_code', 'error_kind'], array_keys($context));
        self::assertSame([InvalidRecordException::class, 5113, 'Validation'], [$context['error_class'], $context['error_code'], $context['error_kind']]);
    }

    #[Test]
    public function reasonCodesAreOnlyTakenFromTheReasonPrefix(): void
    {
        foreach (['see [DF_5111] later' => 'unspecified', 'plain words' => 'unspecified', '[DF_5106] rejected' => 'DF_5106'] as $reason => $code) {
            $logger = self::logger();
            (new LoggingBridge($logger, self::stage(static fn(DataRecord $r): StageResult => StageResult::deadLetter($r, $reason))))
                ->process(new ImmutableRecord(0, []));

            self::assertSame($code, $logger->records[0][2]['reason_code'], $reason);
        }
    }

    #[Test]
    public function lifecycleCallsReachTheInnerStage(): void
    {
        $inner = new class implements StatefulStage, RunAware {
            public int $resets = 0;
            public ?RunContext $run = null;

            public function process(DataRecord $record): StageResult
            {
                return StageResult::continue($record);
            }

            public function name(): string
            {
                return 'stateful';
            }

            public function reset(): void
            {
                ++$this->resets;
            }

            public function beginRun(RunContext $run): void
            {
                $this->run = $run;
            }
        };
        $bridge = new LoggingBridge(self::logger(), $inner);
        $run    = self::runContext();

        $bridge->reset();
        $bridge->beginRun($run);

        self::assertSame([1, $run], [$inner->resets, $inner->run]);
    }

    #[Test]
    public function refusesBufferingAndExpandingStages(): void
    {
        $refused = [
            [self::logger(), SortStage::by('a')],
            [self::logger(), new FlatMapStage(static fn(array $p): array => [$p])],
        ];

        foreach ($refused as $index => [$logger, $stage]) {
            try {
                new LoggingBridge($logger, $stage);
                self::fail("case {$index} must be refused");
            } catch (StageException $e) {
                self::assertSame(DfCode::StageMisconfigured->value, $e->getCode());
            }
        }
    }

    // ── RateLimiterBridge ────────────────────────────────────────────────

    #[Test]
    public function waitingStopsExactlyAtTheBudget(): void
    {
        $limiter = self::denyingLimiter(retryAfter: 1);
        $source  = new RateLimiterBridge(new ArraySource([['a' => 1]]), $limiter, new ThrottlePolicy(key: 'k', maxWaitSeconds: 2));
        $started = hrtime(true);

        try {
            iterator_to_array($source->cursor());
            self::fail('a limiter that never admits must abort the run');
        } catch (SourceReadFailedException $e) {
            self::assertSame(2, $e->waitedSeconds);
            self::assertStringContainsString('the rate limit held after a wait of 2 s', $e->getMessage());
            self::assertStringNotContainsString("'k'", $e->getMessage(), 'the key of the limiter stays out of the message (E-047)');
        }

        $elapsed = (hrtime(true) - $started) / 1e9;
        self::assertSame(3, $limiter->attempts, 'asks, waits 1 s, asks, waits 1 s, asks, gives up');
        self::assertGreaterThanOrEqual(1.9, $elapsed, 'the bridge really waits');
        self::assertLessThan(3.5, $elapsed);
    }

    #[Test]
    public function aZeroRetryAfterStillCountsAsOneSecondOfWaiting(): void
    {
        $limiter = self::denyingLimiter(retryAfter: 0);
        $source  = new RateLimiterBridge(new ArraySource([['a' => 1]]), $limiter, new ThrottlePolicy(maxWaitSeconds: 0));

        $this->expectException(SourceException::class);
        iterator_to_array($source->cursor());
    }

    #[Test]
    public function openAndNameDelegateToTheInnerSource(): void
    {
        $inner = new class implements Source {
            public bool $opened = false;

            public function open(): void
            {
                $this->opened = true;
            }

            public function cursor(): DataCursor
            {
                return new DataCursor((static fn(): \Generator => yield from [])());
            }

            public function count(): ?int
            {
                return 0;
            }

            public function close(): void {}

            public function name(): string
            {
                return 'inner';
            }
        };
        $source = new RateLimiterBridge($inner, self::denyingLimiter(1));
        $source->open();

        self::assertTrue($inner->opened);
        self::assertSame('rate-limited:inner', $source->name());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private static function runContext(): RunContext
    {
        return RunContext::begin(PipelineBuilder::create()->named('logged')->from(new ArraySource([]))->into(new ArraySink())->build());
    }

    /** @param \Closure(DataRecord): StageResult $process */
    private static function stage(\Closure $process): StatefulStage
    {
        return new class ($process) implements StatefulStage {
            public function __construct(private readonly \Closure $process) {}

            public function process(DataRecord $record): StageResult
            {
                return ($this->process)($record);
            }

            public function name(): string
            {
                return 'probe';
            }

            public function reset(): void {}
        };
    }

    private static function logger(): RecordingLogger
    {
        return new RecordingLogger();
    }

    private static function denyingLimiter(int $retryAfter): RateLimiter
    {
        return new class ($retryAfter) implements RateLimiter {
            public int $attempts = 0;

            public function __construct(private readonly int $retryAfter) {}

            public function attempt(string $key, int $cost = 1): RateLimitDecision
            {
                ++$this->attempts;

                return $this->peek($key);
            }

            public function peek(string $key): RateLimitDecision
            {
                return new class ($this->retryAfter) implements RateLimitDecision {
                    public function __construct(
                        public readonly int $retryAfter,
                        public readonly bool $allowed = false,
                        public readonly int $limit = 1,
                        public readonly int $remaining = 0,
                        public readonly int $resetAfter = 1,
                    ) {}
                };
            }

            public function reset(string $key): void {}
        };
    }
}
