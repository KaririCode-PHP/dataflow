<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\TapStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use KaririCode\DataFlow\Tests\Fixture\AttemptsRetryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for executor defects found by runtime review (4.2.0).
 */
#[CoversClass(BatchPipeline::class)]
final class ExecutorSemanticsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/df-exec-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /** @return list<array{n: int}> */
    private function numbers(int $count): array
    {
        return array_map(static fn(int $n): array => ['n' => $n], range(0, $count - 1));
    }

    // ── Failure routing ──────────────────────────────────────────────────

    #[Test]
    public function foreignExceptionFromAnyStageIsDeadLetteredByDefault(): void
    {
        $sink   = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new ArraySource($this->numbers(4)))
            ->pipe(new FilterStage(static fn(array $p): bool => $p['n'] !== 2 ?: throw new \RuntimeException('bad row')))
            ->into($sink)
            ->run();

        self::assertSame(3, $result->writtenCount);
        self::assertSame(1, $result->deadLetterCount);
        self::assertStringContainsString('[DF_5111]', $result->deadLetterRecords[0]->deadLetterReason() ?? '');
    }

    #[Test]
    public function foreignExceptionHonoursSkipPolicy(): void
    {
        $result = DataFlow::pipeline()
            ->from(new ArraySource($this->numbers(4)))
            ->pipe(new TapStage(static fn(DataRecord $r) => $r->payload()['n'] === 1 ? throw new \LogicException('x') : null))
            ->onError(ErrorPolicy::Skip)
            ->into(new ArraySink())
            ->run();

        self::assertSame(1, $result->skippedCount);
        self::assertSame(3, $result->writtenCount);
    }

    #[Test]
    public function foreignExceptionHonoursFailPolicy(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::StageFailed->value);

        DataFlow::pipeline()
            ->from(new ArraySource($this->numbers(3)))
            ->pipe(new FilterStage(static fn(array $p): bool => throw new \RuntimeException('boom')))
            ->onError(ErrorPolicy::Fail)
            ->into(new ArraySink())
            ->run();
    }

    #[Test]
    public function validateStageFailHaltsEvenUnderDeadLetterPipelinePolicy(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::StageFailed->value);

        DataFlow::pipeline()
            ->from(new ArraySource([['email' => '']]))
            ->pipe(new ValidateStage(static fn(array $p): bool|string => $p['email'] !== '' ?: 'email required', ErrorPolicy::Fail))
            ->into(new ArraySink())
            ->run();
    }

    #[Test]
    public function expandingStageFailureIsDeadLetteredNotLost(): void
    {
        $result = DataFlow::pipeline()
            ->from(new ArraySource([['items' => [1, 2]], ['items' => null]]))
            ->pipe(new FlatMapStage(static fn(array $p): mixed => $p['items']))
            ->into(new ArraySink())
            ->run();

        self::assertSame(2, $result->writtenCount);
        self::assertSame(1, $result->deadLetterCount);
    }

    // ── Stop and buffering ───────────────────────────────────────────────

    #[Test]
    public function recordsAdmittedBeforeStopStillRunDownstreamStages(): void
    {
        $sink   = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new ArraySource([['x' => 0]]))
            ->pipe(new FlatMapStage(static fn(): array => [['v' => 1], ['v' => 2], ['v' => 3]]))
            ->pipe(new LimitStage(2))
            ->pipe(new MapStage(static fn(array $p): array => ['v' => $p['v'] * 10]))
            ->into($sink)
            ->run();

        self::assertSame([['v' => 10], ['v' => 20]], $sink->payloads());
        self::assertTrue($result->wasStoppedEarly());
    }

    #[Test]
    public function bufferedWorkIsFinalizedAfterUpstreamStop(): void
    {
        $sink = new ArraySink();
        DataFlow::pipeline()
            ->from(new ArraySource(array_map(static fn(int $i): array => ['k' => $i % 2], range(0, 9))))
            ->pipe(new LimitStage(4))
            ->pipe(GroupByStage::by('k'))
            ->into($sink)
            ->run();

        self::assertSame([['k' => 0, 'count' => 2], ['k' => 1, 'count' => 2]], $sink->payloads());
    }

    // ── Dead letters, poison records, counters ───────────────────────────

    #[Test]
    public function deadLettersReachRoutingSinkButAreNotCountedAsWritten(): void
    {
        $valid  = new ArraySink();
        $dlq    = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new ArraySource([['id' => '1'], ['id' => 'x'], ['id' => '3']]))
            ->withSchema(PipelineSchema::define()->column('id', SchemaType::Integer))
            ->into(BranchSink::validInvalid($valid, $dlq))
            ->run();

        self::assertSame(3, $result->processedCount);
        self::assertSame(2, $result->writtenCount);
        self::assertCount(2, $valid->records());
        self::assertCount(1, $dlq->records());
        self::assertSame(['id' => 'x'], $dlq->records()[0]->payload());
    }

    #[Test]
    public function sourcePoisonRecordIsRoutedByPolicy(): void
    {
        $path = $this->dir . '/poison.csv';
        file_put_contents($path, "id,name\n1,a\n2,b,EXTRA\n3,c\n");

        $result = DataFlow::pipeline()->from(new CsvSource($path))->into(new ArraySink())->run();

        self::assertSame(3, $result->processedCount);
        self::assertSame(2, $result->writtenCount);
        self::assertSame(['2', 'b', 'EXTRA'], $result->deadLetterRecords[0]->payload());
        self::assertStringContainsString('CSV row 3 has 3 fields', $result->deadLetterRecords[0]->deadLetterReason() ?? '');

        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::RecordRejected->value);
        DataFlow::pipeline()->from(new CsvSource($path))->onError(ErrorPolicy::Fail)->into(new ArraySink())->run();
    }

    #[Test]
    public function deadLetterCountIncludesOverflow(): void
    {
        $result = DataFlow::pipeline()
            ->from(new ArraySource($this->numbers(5)))
            ->pipe(new MapStage(static fn(): never => throw new \RuntimeException('always')))
            ->withDeadLetterCapacity(2)
            ->into(new ArraySink())
            ->run();

        self::assertSame(5, $result->deadLetterCount);
        self::assertCount(2, $result->deadLetterRecords);
        self::assertSame(3, $result->deadLetterOverflow());
        self::assertSame(0.0, $result->successRate());
    }

    // ── Repeatability ────────────────────────────────────────────────────

    #[Test]
    public function definitionRunsIdenticallyTwice(): void
    {
        $sink = new ArraySink();
        $def  = DataFlow::pipeline()
            ->from(new ArraySource([['e' => 'a'], ['e' => 'a'], ['e' => 'b'], ['e' => 'c']]))
            ->pipe(DeduplicateStage::byField('e'))
            ->pipe(new LimitStage(2))
            ->pipe(new MapStage(static fn(array $p): array => $p['e'] === 'b' ? throw new \RuntimeException('b') : $p))
            ->into($sink)
            ->build();

        $first  = DataFlow::run($def);
        $firstPayloads = $sink->payloads();
        $second = DataFlow::run($def);

        self::assertSame($firstPayloads, $sink->payloads());
        self::assertSame([['e' => 'a']], $sink->payloads());
        self::assertSame(1, $first->deadLetterCount);
        self::assertSame(1, $second->deadLetterCount, 'dead-letter queue must not accumulate across runs');
    }

    #[Test]
    public function runIsNotReentrant(): void
    {
        $pipeline = null;
        $def      = DataFlow::pipeline()
            ->from(new ArraySource([['n' => 1]]))
            ->pipe(new TapStage(static function () use (&$pipeline): void {
                $pipeline->run();
            }))
            ->into(new ArraySink())
            ->build();
        $pipeline = new BatchPipeline($def);

        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::PipelineAlreadyRunning->value);
        $pipeline->run();
    }

    // ── Retry, progress, cadence ─────────────────────────────────────────

    #[Test]
    public function retryFromDefinitionCoversForeignExceptions(): void
    {
        $failures = [];
        $result   = DataFlow::pipeline()
            ->from(new ArraySource($this->numbers(3)))
            ->pipe(new FilterStage(static function (array $p) use (&$failures): bool {
                if (!isset($failures[$p['n']])) {
                    $failures[$p['n']] = true;
                    throw new \RuntimeException('transient');
                }
                return true;
            }))
            ->withRetry(new AttemptsRetryPolicy(maxAttempts: 2))
            ->into(new ArraySink())
            ->run();

        self::assertSame(3, $result->writtenCount);
        self::assertSame(0, $result->deadLetterCount);
    }

    #[Test]
    public function progressReportsFinalTickAndCountsSourceOnce(): void
    {
        $source = new class implements Source {
            public int $countCalls = 0;
            public function open(): void {}
            public function cursor(): DataCursor
            {
                return new DataCursor((static function (): \Generator {
                    foreach (range(1, 5) as $i) {
                        yield ['i' => $i];
                    }
                })());
            }
            public function count(): ?int
            {
                ++$this->countCalls;
                return 5;
            }
            public function close(): void {}
            public function name(): string
            {
                return 'counted';
            }
        };

        $ticks = [];
        DataFlow::pipeline()->from($source)->withBatchSize(2)
            ->withProgressReporter(static function (int $done, int $total) use (&$ticks): void {
                $ticks[] = [$done, $total];
            })
            ->into(new ArraySink())->run();

        self::assertSame([[2, 5], [4, 5], [5, 5]], $ticks);
        self::assertSame(1, $source->countCalls);
    }

    #[Test]
    public function microBatchFlushesOnElapsedTime(): void
    {
        $flushes = static function (PipelineMode $mode): int {
            $sink = new class implements Sink {
                public int $flushes = 0;
                public function open(): void {}
                public function write(DataRecord $record): void {}
                public function flush(): void
                {
                    ++$this->flushes;
                }
                public function writtenCount(): int
                {
                    return 0;
                }
                public function close(): void {}
                public function name(): string
                {
                    return 'counting';
                }
            };
            $slow = new GeneratorSource(static function (): \Generator {
                foreach (range(1, 4) as $i) {
                    usleep(15_000);
                    yield ['i' => $i];
                }
            });
            DataFlow::pipeline()->from($slow)->inMode($mode)->withBatchSize(1_000)->flushEvery(5)->into($sink)->run();
            return $sink->flushes;
        };

        self::assertSame(0, $flushes(PipelineMode::Batch));
        self::assertGreaterThanOrEqual(3, $flushes(PipelineMode::MicroBatch));
    }

    // ── Checkpoint ───────────────────────────────────────────────────────

    #[Test]
    public function checkpointResumesAfterCrashAtLeastOnce(): void
    {
        $data  = $this->numbers(10);
        $crash = new MapStage(static fn(array $p): array => $p['n'] === 7 ? throw new \RuntimeException('crash') : $p);

        try {
            DataFlow::pipeline()->from(new ArraySource($data))->pipe($crash)->onError(ErrorPolicy::Fail)
                ->withBatchSize(3)->withCheckpoint(new Checkpoint('job', $this->dir))->into(new ArraySink())->run();
            self::fail('first run must crash');
        } catch (PipelineException) {
        }

        self::assertSame(5, (new Checkpoint('job', $this->dir))->resumeFrom());

        $sink   = new ArraySink();
        $result = DataFlow::pipeline()->from(new ArraySource($data))->withBatchSize(3)
            ->withCheckpoint(new Checkpoint('job', $this->dir))->into($sink)->run();

        self::assertTrue($result->wasResumed());
        self::assertSame(5, $result->resumedFromIndex);
        self::assertSame([6, 7, 8, 9], array_column($sink->payloads(), 'n'));
        self::assertFalse((new Checkpoint('job', $this->dir))->hasCheckpoint(), 'checkpoint is cleared on success');
    }

    #[Test]
    public function checkpointWithBufferingStageIsRejected(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::PipelineMisconfigured->value);

        DataFlow::pipeline()->from(new ArraySource([]))->pipe(GroupByStage::by('k'))
            ->withCheckpoint(new Checkpoint('agg', $this->dir))->into(new ArraySink())->build();
    }

    // ── Observers and builder ────────────────────────────────────────────

    #[Test]
    public function observersSeeLifecycleAndAreFailOpen(): void
    {
        $log = new \ArrayObject();
        $observer = new class ($log) implements PipelineObserver {
            public function __construct(private \ArrayObject $log) {}
            public function onStart(RunContext $run): void
            {
                $this->log[] = 'start:' . $run->pipelineName();
            }
            public function onComplete(RunContext $run, PipelineResult $result): void
            {
                $this->log[] = 'complete:' . $result->processedCount;
            }
            public function onFailure(RunContext $run, \Throwable $error, int $lastProcessedIndex): void
            {
                $this->log[] = 'failure:' . $lastProcessedIndex;
            }
        };
        $throwing = new class implements PipelineObserver {
            public function onStart(RunContext $run): void
            {
                throw new \RuntimeException('observer bug');
            }
            public function onComplete(RunContext $run, PipelineResult $result): void
            {
                throw new \RuntimeException('observer bug');
            }
            public function onFailure(RunContext $run, \Throwable $error, int $lastProcessedIndex): void {}
        };

        DataFlow::pipeline()->named('obs')->from(new ArraySource($this->numbers(2)))
            ->observedBy($throwing)->observedBy($observer)->into(new ArraySink())->run();

        try {
            DataFlow::pipeline()->named('obs')->from(new ArraySource($this->numbers(3)))
                ->pipe(new MapStage(static fn(array $p): array => $p['n'] === 1 ? throw new \RuntimeException('x') : $p))
                ->onError(ErrorPolicy::Fail)->observedBy($observer)->into(new ArraySink())->run();
        } catch (PipelineException) {
        }

        self::assertSame(['start:obs', 'complete:2', 'start:obs', 'failure:1'], $log->getArrayCopy());
    }

    #[Test]
    public function fluentProxyIsImmutableSoBranchesDoNotAlias(): void
    {
        $base  = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]));
        $sinkA = new ArraySink();
        $sinkB = new ArraySink();

        $base->into($sinkA)->run();

        self::assertCount(1, $sinkA->records());
        self::assertCount(0, $sinkB->records());

        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::PipelineMissingSink->value);
        $base->run();
    }

    #[Test]
    public function definitionRejectsNonStageEntries(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::PipelineMisconfigured->value);

        new PipelineDefinition(new ArraySource([]), ['not a stage'], new ArraySink());
    }
}
