<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core;

use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\ValueObject\TraceId;
use KaririCode\DataFlow\ValueObject\RunOutcome;
use KaririCode\DataFlow\ValueObject\RecordCounts;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\PipelineResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\DataCursor::class)]
#[CoversClass(\KaririCode\DataFlow\Core\PipelineResult::class)]
final class DataCursorAndResultTest extends TestCase
{
    // ── DataCursor ───────────────────────────────────────────────────────

    #[Test]
    public function cursorIteratesAllRecords(): void
    {
        $cursor = new DataCursor($this->makeGenerator([10, 20, 30]));

        $collected = [];
        foreach ($cursor as $key => $record) {
            $collected[$key] = $record->payload();
        }

        self::assertSame([0 => 10, 1 => 20, 2 => 30], $collected);
    }

    #[Test]
    public function cursorAssignsSequentialIndices(): void
    {
        $cursor  = new DataCursor($this->makeGenerator(['a', 'b', 'c']));
        $indices = [];

        foreach ($cursor as $record) {
            $indices[] = $record->index();
        }

        self::assertSame([0, 1, 2], $indices);
    }

    #[Test]
    public function cursorPreservesExistingDataRecords(): void
    {
        $existing = new ImmutableRecord(99, 'existing');

        $cursor = new DataCursor((function () use ($existing): \Generator {
            yield $existing;
        })());

        foreach ($cursor as $record) {
            // When the generator yields a DataRecord directly, it is preserved
            self::assertSame($existing, $record);
        }
    }

    #[Test]
    public function emptyCursorIsNotValid(): void
    {
        $cursor = new DataCursor((fn(): \Generator => yield from [])());

        $count = 0;
        foreach ($cursor as $_) {
            ++$count;
        }

        self::assertSame(0, $count);
    }

    #[Test]
    public function cursorValidAndCurrentBeforeIteration(): void
    {
        $cursor = new DataCursor($this->makeGenerator([42]));

        self::assertTrue($cursor->valid());
        self::assertSame(42, $cursor->current()->payload());
    }

    // ── PipelineResult ───────────────────────────────────────────────────

    #[Test]
    public function successRateIsOneForPerfectRun(): void
    {
        $result = self::pipelineResult(
            processed: 100,
            written: 100,
            skipped: 0,
            deadLettered: 0,
            elapsed: 1.0,
        );

        self::assertSame(1.0, $result->successRate());
        self::assertFalse($result->wasStoppedEarly());
    }

    #[Test]
    public function successRateCountsOnlyDeadLettersAsFailures(): void
    {
        // 100 processed, 80 written, 10 filtered (skip), 10 dead-lettered
        $result = self::pipelineResult(100, 80, 10, 10, 2.0);

        self::assertEqualsWithDelta(0.90, $result->successRate(), 0.001);
    }

    #[Test]
    public function successRateIsNotLoweredByAggregationOrFiltering(): void
    {
        // GroupBy: 1000 records folded into 3 groups, nothing failed
        $result = self::pipelineResult(1000, 3, 0, 0, 1.0);

        self::assertSame(1.0, $result->successRate());
    }

    #[Test]
    public function successRateIsOneForEmptyPipeline(): void
    {
        $result = self::pipelineResult(0, 0, 0, 0, 0.1);

        self::assertSame(1.0, $result->successRate());
    }

    #[Test]
    public function resultReportsDeadLetterOverflowAndResumptionIndependently(): void
    {
        $retained = new ImmutableRecord(0, ['id' => 1], deadLetterReason: 'rejected');
        $result = self::pipelineResult(10, 3, 0, 7, 1.0, deadLetters: [$retained], resumedFrom: 0);
        self::assertSame(6, $result->deadLetterOverflow());
        self::assertTrue($result->wasResumed());
        self::assertEqualsWithDelta(0.3, $result->successRate(), 0.0001);
        self::assertSame(0, self::pipelineResult(1, 1, 0, 0, 1.0)->deadLetterOverflow());
        self::assertFalse(self::pipelineResult(1, 1, 0, 0, 1.0)->wasResumed());
    }

    #[Test]
    public function throughputCalculation(): void
    {
        $result = self::pipelineResult(1000, 1000, 0, 0, 2.0);

        self::assertEqualsWithDelta(500.0, $result->throughput(), 0.1);
    }

    #[Test]
    public function throughputIsZeroForZeroElapsed(): void
    {
        $result = self::pipelineResult(100, 100, 0, 0, 0.0);

        self::assertSame(0.0, $result->throughput());
    }

    #[Test]
    public function wasStoppedEarly(): void
    {
        $stopped = self::pipelineResult(50, 50, 0, 0, 0.5, stoppedReason: 'stop directive');
        $normal  = self::pipelineResult(100, 100, 0, 0, 1.0);

        self::assertTrue($stopped->wasStoppedEarly());
        self::assertFalse($normal->wasStoppedEarly());
    }

    #[Test]
    public function summaryContainsAllFields(): void
    {
        $result  = self::pipelineResult(200, 180, 15, 5, 1.5);
        $summary = $result->summary();

        self::assertStringContainsString('processed=200', $summary);
        self::assertStringContainsString('written=180', $summary);
        self::assertStringContainsString('skipped=15', $summary);
        self::assertStringContainsString('dead-letter=5', $summary);
        self::assertStringContainsString('elapsed=1.500s', $summary);
        self::assertStringContainsString('throughput=', $summary);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function makeGenerator(array $items): \Generator
    {
        foreach ($items as $item) {
            yield $item;
        }
    }

    /** @param list<DataRecord> $deadLetters */
    private static function pipelineResult(
        int $processed,
        int $written,
        int $skipped,
        int $deadLettered,
        float $elapsed,
        ?string $stoppedReason = null,
        array $deadLetters = [],
        int $resumedFrom = -1,
    ): PipelineResult {
        return new PipelineResult(
            TraceId::generate(),
            new RecordCounts($processed, $written, $skipped, $deadLettered),
            $elapsed,
            new RunOutcome($deadLetters, $stoppedReason, $resumedFrom),
        );
    }
}
