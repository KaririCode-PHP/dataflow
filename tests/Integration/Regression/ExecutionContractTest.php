<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Exception\RecordRejectedException;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\DeadLetterRoutingSink;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\SortStage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Observable contract of BatchPipeline: resources, flushing, progress, stops and retries.
 */
final class ExecutionContractTest extends TestCase
{
    // ── Resources open once and close once, on every path ────────────────

    #[Test]
    public function aSuccessfulRunOpensAndClosesEachResourceOnce(): void
    {
        $log = new \ArrayObject();
        DataFlow::pipeline()->from(self::source($log, 2))->into(self::sink($log))->run();

        self::assertSame(['source.open', 'sink.open', 'sink.write', 'sink.write', 'source.close', 'sink.close'], $log->getArrayCopy());
    }

    #[Test]
    public function aFailingStageStillClosesEachResourceOnce(): void
    {
        $log = new \ArrayObject();

        try {
            DataFlow::pipeline()->from(self::source($log, 1))->pipe(self::failing())->onError(ErrorPolicy::Fail)->into(self::sink($log))->run();
            self::fail('the stage failure must halt the run');
        } catch (PipelineException) {
        }

        self::assertSame(['source.open', 'sink.open', 'source.close', 'sink.close'], $log->getArrayCopy());
    }

    #[Test]
    public function aSourceThatFailsToCloseDoesNotLeaveTheSinkOpen(): void
    {
        $log = new \ArrayObject();

        try {
            DataFlow::pipeline()->from(self::source($log, 1, closeFails: true))->into(self::sink($log))->run();
            self::fail('the close failure must surface');
        } catch (\RuntimeException $e) {
            self::assertSame('source close failed', $e->getMessage());
        }

        self::assertSame(1, self::occurrences($log, 'sink.close'));
        self::assertSame(1, self::occurrences($log, 'source.close'));
    }

    #[Test]
    public function aSinkThatFailsToCloseFailsTheRunWithoutClosingTheSourceTwice(): void
    {
        $log = new \ArrayObject();

        try {
            DataFlow::pipeline()->from(self::source($log, 1))->into(self::sink($log, closeFails: true))->run();
            self::fail('the final flush failure must fail the run');
        } catch (\RuntimeException $e) {
            self::assertSame('sink close failed', $e->getMessage());
        }

        self::assertSame(1, self::occurrences($log, 'source.close'));
    }

    #[Test]
    public function aSourceThatFailsToOpenClosesNothingAndReportsNoRecord(): void
    {
        $log      = new \ArrayObject();
        $observer = self::observer();

        try {
            DataFlow::pipeline()->from(self::source($log, 1, openFails: true))->observedBy($observer)->into(self::sink($log))->run();
            self::fail('the open failure must surface');
        } catch (\RuntimeException) {
        }

        self::assertSame(['source.open'], $log->getArrayCopy());
        self::assertSame(['start', 'failure:-1'], $observer->events);
    }

    // ── Result values ────────────────────────────────────────────────────

    #[Test]
    public function elapsedTimeIsMeasuredInSecondsAndNoResumeIsMinusOne(): void
    {
        $result = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))->into(new ArraySink())->run();

        self::assertGreaterThanOrEqual(0.0, $result->elapsedSeconds);
        self::assertLessThan(60.0, $result->elapsedSeconds);
        self::assertSame(-1, $result->resumedFromIndex);
        self::assertFalse($result->wasResumed());
    }

    // ── Stop directives ──────────────────────────────────────────────────

    #[Test]
    public function aStopEndsConsumptionAndTheFirstReasonWins(): void
    {
        $sink   = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new ArraySource(array_map(static fn(int $n): array => ['n' => $n], range(10, 1))))
            ->pipe(new LimitStage(3, 'first'))
            ->pipe(new SortStage('n'))
            ->pipe(new LimitStage(1, 'second'))
            ->into($sink)
            ->run();

        self::assertSame(4, $result->processedCount, 'the source is no longer read after the stop');
        self::assertSame([['n' => 8]], $sink->payloads());
        self::assertSame('limit of 3 records reached', $result->stoppedReason);
    }

    #[Test]
    public function aStopReasonDefaultsToTheStageName(): void
    {
        foreach (['enough' => 'enough', '' => "stop directive from stage 'halt'"] as $reason => $expected) {
            $result = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))
                ->pipe(self::stage('halt', static fn(DataRecord $r): StageResult => StageResult::stop($r, $reason)))
                ->into(new ArraySink())->run();

            self::assertSame($expected, $result->stoppedReason);
        }
    }

    #[Test]
    public function insideAnExpandedBatchAFailureSkipsOneRecordButAStopDropsTheRest(): void
    {
        $expand = new FlatMapStage(static fn(array $p): array => [['n' => 1], ['n' => 2], ['n' => 3]]);
        $failOnTwo = new MapStage(static fn(array $p): array => $p['n'] === 2 ? throw new \RuntimeException('two') : $p);
        $stopOnTwo = self::stage('stop-on-two', static fn(DataRecord $r): StageResult => $r->payload()['n'] === 2 ? StageResult::stop($r, 'two') : StageResult::continue($r));

        $failed = DataFlow::pipeline()->from(new ArraySource([['x' => 0]]))->pipe($expand)->pipe($failOnTwo)->into(new ArraySink())->run();
        self::assertSame([2, 1], [$failed->writtenCount, $failed->deadLetterCount]);

        $stopped = DataFlow::pipeline()->from(new ArraySource([['x' => 0]]))->pipe($expand)->pipe($stopOnTwo)->into(new ArraySink())->run();
        self::assertSame([1, 'two'], [$stopped->writtenCount, $stopped->stoppedReason]);
    }

    #[Test]
    public function expandingStagesAreCheckedAndAFailedExpansionSkipsOnlyItsRecord(): void
    {
        $broken = new class implements ExpandingStage {
            public function expand(DataRecord $record): array
            {
                return ['not a record'];
            }

            public function process(DataRecord $record): StageResult
            {
                return StageResult::continue($record);
            }

            public function name(): string
            {
                return 'broken';
            }
        };
        $result = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))->pipe($broken)->into(new ArraySink())->run();
        self::assertSame(1, $result->deadLetterCount);
        self::assertStringContainsString('expand() must return DataRecord instances', (string) $result->deadLetterRecords[0]->deadLetterReason());

        $three  = new FlatMapStage(static fn(array $p): array => [['n' => 1], ['n' => 2], ['n' => 3]]);
        $second = new FlatMapStage(static fn(array $p): array => $p['n'] === 2 ? throw new \RuntimeException('two') : [$p]);
        $result = DataFlow::pipeline()->from(new ArraySource([['x' => 0]]))->pipe($three)->pipe($second)->into(new ArraySink())->run();
        self::assertSame([2, 1], [$result->writtenCount, $result->deadLetterCount]);
    }

    // ── Error policies and outcomes ──────────────────────────────────────

    #[Test]
    public function skipPolicyAndDeadLetterOutcomesAreCountedSeparately(): void
    {
        $skipped = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))->pipe(self::failing())->onError(ErrorPolicy::Skip)->into(new ArraySink())->run();
        self::assertSame([0, 1, 0], [$skipped->writtenCount, $skipped->skippedCount, $skipped->deadLetterCount]);

        $rejected = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))
            ->pipe(self::stage('reject', static fn(DataRecord $r): StageResult => StageResult::deadLetter($r, 'nope')))
            ->into(new ArraySink())->run();
        self::assertSame([0, 0, 1], [$rejected->writtenCount, $rejected->skippedCount, $rejected->deadLetterCount]);
        self::assertSame('nope', $rejected->deadLetterRecords[0]->deadLetterReason());

        $grouped = DataFlow::pipeline()->from(new ArraySource([['k' => 'a'], ['k' => 'a'], ['k' => 'b']]))->pipe(GroupByStage::by('k'))->into(new ArraySink())->run();
        self::assertSame([2, 0], [$grouped->writtenCount, $grouped->deadLetterCount]);
    }

    #[Test]
    public function aPoisonRecordUnderFailNamesItsSourceAndKeepsItsReason(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'df-poison-');
        file_put_contents($csv, "id,name\n1,a\n2\n");

        try {
            DataFlow::pipeline()->from(new CsvSource($csv))->onError(ErrorPolicy::Fail)->into(new ArraySink())->run();
            self::fail('a poison record must halt a Fail pipeline');
        } catch (RecordRejectedException $e) {
            self::assertSame('csv:' . basename($csv), $e->origin);
            self::assertStringContainsString('CSV row 3 has 1 fields', (string) $e->deadLetterReason);
            self::assertStringContainsString('rejected by source "csv:' . basename($csv) . '"', $e->getMessage());
        } finally {
            unlink($csv);
        }
    }

    #[Test]
    public function theExecutorWaitsForTheRetryPolicysDelay(): void
    {
        $policy = new class implements RetryPolicy {
            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                return $attempt < 2;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return 150;
            }
        };
        $started = hrtime(true);
        $result  = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))->pipe(self::failing())->withRetry($policy)->into(new ArraySink())->run();

        self::assertSame(1, $result->deadLetterCount);
        self::assertGreaterThanOrEqual(0.14, (hrtime(true) - $started) / 1e9);
    }

    // ── Flush cadence per mode ───────────────────────────────────────────

    #[Test]
    public function streamModeFlushesAfterEveryWriteIncludingRoutedDeadLetters(): void
    {
        $log = new \ArrayObject();
        DataFlow::pipeline()->inMode(PipelineMode::Stream)
            ->from(new ArraySource([['ok' => true], ['ok' => false]]))
            ->pipe(self::stage('gate', static fn(DataRecord $r): StageResult => $r->payload()['ok'] ? StageResult::continue($r) : StageResult::deadLetter($r, 'no')))
            ->into(self::sink($log))
            ->run();

        self::assertSame(['sink.open', 'sink.write', 'sink.flush', 'sink.write', 'sink.flush', 'sink.close'], $log->getArrayCopy());
    }

    #[Test]
    public function microBatchFlushesOnElapsedTimeNotOnEveryRecord(): void
    {
        $slow = static fn(): GeneratorSource => new GeneratorSource(static function (): \Generator {
            foreach ([1, 2, 3] as $n) {
                usleep(3_000);

                yield ['n' => $n];
            }
        });

        $quiet = new \ArrayObject();
        DataFlow::pipeline()->inMode(PipelineMode::MicroBatch)->withBatchSize(1_000)->flushEvery(60_000)->from($slow())->into(self::sink($quiet))->run();
        self::assertSame(0, self::occurrences($quiet, 'sink.flush'), 'interval not reached and no batch boundary');

        $busy = new \ArrayObject();
        DataFlow::pipeline()->inMode(PipelineMode::MicroBatch)->withBatchSize(1_000)->flushEvery(1)->from($slow())->into(self::sink($busy))->run();
        self::assertSame(3, self::occurrences($busy, 'sink.flush'), 'one flush per record once 1 ms has passed');
    }

    // ── Progress reporting ───────────────────────────────────────────────

    #[Test]
    public function progressReportsEachBoundaryAndAFinalCallOnlyWhenItAddsInformation(): void
    {
        foreach ([4 => [[2, -1], [4, -1]], 3 => [[2, -1], [3, -1]], 0 => []] as $records => $expected) {
            $calls = [];
            DataFlow::pipeline()
                ->from(new GeneratorSource(static fn(): array => array_fill(0, $records, ['a' => 1])))
                ->withBatchSize(2)
                ->withProgressReporter(static function (int $done, int $total) use (&$calls): void {
                    $calls[] = [$done, $total];
                })
                ->into(new ArraySink())
                ->run();

            self::assertSame($expected, $calls, "{$records} records");
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private static function occurrences(\ArrayObject $log, string $event): int
    {
        return count(array_keys($log->getArrayCopy(), $event, true));
    }

    private static function failing(): Stage
    {
        return new MapStage(static fn(): never => throw new \RuntimeException('boom'));
    }

    /** @param \Closure(DataRecord): StageResult $process */
    private static function stage(string $name, \Closure $process): Stage
    {
        return new class ($name, $process) implements Stage {
            public function __construct(private readonly string $label, private readonly \Closure $process) {}

            public function process(DataRecord $record): StageResult
            {
                return ($this->process)($record);
            }

            public function name(): string
            {
                return $this->label;
            }
        };
    }

    private static function source(\ArrayObject $log, int $records, bool $openFails = false, bool $closeFails = false): Source
    {
        return new class ($log, $records, $openFails, $closeFails) implements Source {
            public function __construct(
                private readonly \ArrayObject $log,
                private readonly int $records,
                private readonly bool $openFails,
                private readonly bool $closeFails,
            ) {}

            public function open(): void
            {
                $this->log[] = 'source.open';

                if ($this->openFails) {
                    throw new \RuntimeException('source open failed');
                }
            }

            public function cursor(): DataCursor
            {
                $records = $this->records;

                return new DataCursor((static function () use ($records): \Generator {
                    for ($i = 0; $i < $records; ++$i) {
                        yield new ImmutableRecord($i, ['i' => $i]);
                    }
                })());
            }

            public function count(): ?int
            {
                return $this->records;
            }

            public function close(): void
            {
                $this->log[] = 'source.close';

                if ($this->closeFails) {
                    throw new \RuntimeException('source close failed');
                }
            }

            public function name(): string
            {
                return 'spy';
            }
        };
    }

    private static function sink(\ArrayObject $log, bool $closeFails = false): DeadLetterRoutingSink
    {
        return new class ($log, $closeFails) implements DeadLetterRoutingSink {
            private int $written = 0;

            public function __construct(private readonly \ArrayObject $log, private readonly bool $closeFails) {}

            public function open(): void
            {
                $this->log[] = 'sink.open';
            }

            public function write(DataRecord $record): void
            {
                $this->log[] = 'sink.write';
                ++$this->written;
            }

            public function flush(): void
            {
                $this->log[] = 'sink.flush';
            }

            public function writtenCount(): int
            {
                return $this->written;
            }

            public function close(): void
            {
                $this->log[] = 'sink.close';

                if ($this->closeFails) {
                    throw new \RuntimeException('sink close failed');
                }
            }

            public function name(): string
            {
                return 'spy';
            }

            public function routesDeadLetters(): bool
            {
                return true;
            }
        };
    }

    private static function observer(): PipelineObserver
    {
        return new class implements PipelineObserver {
            /** @var list<string> */
            public array $events = [];

            public function onStart(RunContext $run): void
            {
                $this->events[] = 'start';
            }

            public function onComplete(RunContext $run, PipelineResult $result): void
            {
                $this->events[] = 'complete';
            }

            public function onFailure(RunContext $run, \Throwable $error, int $lastProcessedIndex): void
            {
                $this->events[] = "failure:{$lastProcessedIndex}";
            }
        };
    }
}
