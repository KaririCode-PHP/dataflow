<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration;

use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\SortStage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Integration coverage for BufferingStage finalization through the pipeline.
 *
 * These tests lock in the V4.1.1 fix where BatchPipeline detects
 * BufferingStage instances and calls finalize() after source exhaustion.
 * Prior to the fix, GroupBy/Sort output never reached the sink.
 */
final class BufferingStageIntegrationTest extends TestCase
{
    // ── GroupByStage end-to-end ──────────────────────────────────────────

    #[Test]
    public function groupByEmitsAggregatedRecordsToSink(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->named('groupby-e2e')
            ->from(new ArraySource([
                ['dept' => 'Eng', 'salary' => 100],
                ['dept' => 'Eng', 'salary' => 200],
                ['dept' => 'HR',  'salary' => 150],
            ]))
            ->pipe(GroupByStage::byWith(['dept'], [
                Sum::ofAs('salary', 'total'),
                new Count('headcount'),
            ]))
            ->into($sink)
            ->run();

        // The fix: aggregated records must actually reach the sink.
        $this->assertCount(2, $sink->records());

        $byDept = [];
        foreach ($sink->payloads() as $p) {
            $byDept[$p['dept']] = $p;
        }

        $this->assertSame(300, $byDept['Eng']['total']);
        $this->assertSame(2, $byDept['Eng']['headcount']);
        $this->assertSame(150, $byDept['HR']['total']);
        $this->assertSame(1, $byDept['HR']['headcount']);
    }

    #[Test]
    public function groupByCountResultIsWrittenCount(): void
    {
        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->from(new ArraySource([
                ['country' => 'BR'],
                ['country' => 'US'],
                ['country' => 'BR'],
            ]))
            ->pipe(GroupByStage::by('country'))
            ->into($sink)
            ->run();

        // 3 source records processed, 2 grouped records written.
        $this->assertSame(3, $result->processedCount);
        $this->assertSame(2, $result->writtenCount);
        $this->assertCount(2, $sink->records());
    }

    // ── BUG-11 regression: key fidelity ──────────────────────────────────

    #[Test]
    public function groupByPreservesIntegerKeyType(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->from(new ArraySource([
                ['user_id' => 1, 'amount' => 10],
                ['user_id' => 2, 'amount' => 20],
                ['user_id' => 1, 'amount' => 5],
            ]))
            ->pipe(GroupByStage::byWith(['user_id'], [Sum::ofAs('amount', 'total')]))
            ->into($sink)
            ->run();

        $this->assertCount(2, $sink->records());

        foreach ($sink->payloads() as $p) {
            // The key must stay an int, not be stringified by a round-trip.
            $this->assertIsInt($p['user_id']);
        }
    }

    #[Test]
    public function groupByHandlesPipeAndColonInKeyValues(): void
    {
        $sink = new ArraySink();

        // Values containing the old delimiter characters must not crash
        // or be mis-grouped. These would have broken the V4.1.0 string codec.
        DataFlow::pipeline()
            ->from(new ArraySource([
                ['path' => 'a|b:c', 'n' => 1],
                ['path' => 'a|b:c', 'n' => 1],
                ['path' => 'x:y|z', 'n' => 1],
            ]))
            ->pipe(GroupByStage::by('path'))
            ->into($sink)
            ->run();

        $this->assertCount(2, $sink->records());

        $byPath = [];
        foreach ($sink->payloads() as $p) {
            $byPath[$p['path']] = $p['count'];
        }

        $this->assertSame(2, $byPath['a|b:c']);
        $this->assertSame(1, $byPath['x:y|z']);
    }

    // ── GroupBy with upstream and downstream stages ──────────────────────

    #[Test]
    public function filterBeforeGroupByThenMapAfter(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->from(new ArraySource([
                ['team' => 'A', 'pts' => 10, 'active' => true],
                ['team' => 'A', 'pts' => 20, 'active' => false],
                ['team' => 'B', 'pts' => 30, 'active' => true],
            ]))
            ->pipe(new FilterStage(fn($p) => $p['active'] === true))
            ->pipe(GroupByStage::byWith(['team'], [Sum::ofAs('pts', 'total')]))
            ->pipe(new MapStage(fn($p) => [...$p, 'label' => "{$p['team']}={$p['total']}"]))
            ->into($sink)
            ->run();

        // Only active records (A:10, B:30) survive the filter before grouping.
        $this->assertCount(2, $sink->records());

        $labels = array_map(fn($p) => $p['label'], $sink->payloads());
        sort($labels);
        $this->assertSame(['A=10', 'B=30'], $labels);
    }

    // ── SortStage end-to-end ─────────────────────────────────────────────

    #[Test]
    public function sortEmitsSortedRecordsToSink(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->named('sort-e2e')
            ->from(new ArraySource([
                ['score' => 30],
                ['score' => 10],
                ['score' => 20],
            ]))
            ->pipe(SortStage::by('score'))
            ->into($sink)
            ->run();

        $this->assertCount(3, $sink->records());
        $this->assertSame(
            [10, 20, 30],
            array_map(fn($p) => $p['score'], $sink->payloads()),
        );
    }

    #[Test]
    public function sortDescendingThroughPipeline(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->from(new ArraySource([
                ['name' => 'Alice'],
                ['name' => 'Charlie'],
                ['name' => 'Bob'],
            ]))
            ->pipe(SortStage::byDesc('name'))
            ->into($sink)
            ->run();

        $this->assertSame(
            ['Charlie', 'Bob', 'Alice'],
            array_map(fn($p) => $p['name'], $sink->payloads()),
        );
    }

    // ── Chained buffering: GroupBy then Sort ─────────────────────────────

    #[Test]
    public function groupByThenSortChained(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->from(new ArraySource([
                ['region' => 'south', 'sales' => 50],
                ['region' => 'north', 'sales' => 90],
                ['region' => 'south', 'sales' => 30],
                ['region' => 'north', 'sales' => 10],
            ]))
            ->pipe(GroupByStage::byWith(['region'], [Sum::ofAs('sales', 'total')]))
            ->pipe(SortStage::byDesc('total'))
            ->into($sink)
            ->run();

        // south=80, north=100 → sorted desc by total → north first.
        $this->assertCount(2, $sink->records());
        $payloads = $sink->payloads();
        $this->assertSame('north', $payloads[0]['region']);
        $this->assertSame(100, $payloads[0]['total']);
        $this->assertSame('south', $payloads[1]['region']);
        $this->assertSame(80, $payloads[1]['total']);
    }
}
