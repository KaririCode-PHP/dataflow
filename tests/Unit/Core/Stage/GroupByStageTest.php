<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Stage;

use KaririCode\DataFlow\Core\Aggregation\Avg;
use KaririCode\DataFlow\Core\Aggregation\Collect;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\Max;
use KaririCode\DataFlow\Core\Aggregation\Min;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GroupByStageTest extends TestCase
{
    private function record(array $payload, int $index = 0): ImmutableRecord
    {
        return new ImmutableRecord($index, $payload);
    }

    private function loadStage(GroupByStage $stage, array $payloads): void
    {
        foreach ($payloads as $i => $payload) {
            $stage->process($this->record($payload, $i));
        }
    }

    // ── Count ────────────────────────────────────────────────────────────

    #[Test]
    public function groupByWithCount(): void
    {
        $stage = GroupByStage::by('country');
        $this->loadStage($stage, [
            ['country' => 'BR', 'name' => 'Alice'],
            ['country' => 'US', 'name' => 'Bob'],
            ['country' => 'BR', 'name' => 'Carlos'],
        ]);

        $groups = $stage->finalize();
        $this->assertCount(2, $groups);

        $byCountry = [];
        foreach ($groups as $g) {
            $p = $g->payload();
            $byCountry[$p['country']] = $p['count'];
        }

        $this->assertSame(2, $byCountry['BR']);
        $this->assertSame(1, $byCountry['US']);
    }

    // ── Sum + Avg ────────────────────────────────────────────────────────

    #[Test]
    public function groupByWithSumAndAvg(): void
    {
        $stage = GroupByStage::byWith(['dept'], [
            Sum::ofAs('salary', 'total_salary'),
            Avg::ofAs('salary', 'avg_salary'),
            new Count('headcount'),
        ]);

        $this->loadStage($stage, [
            ['dept' => 'Eng', 'salary' => 100],
            ['dept' => 'Eng', 'salary' => 200],
            ['dept' => 'HR',  'salary' => 150],
        ]);

        $groups = $stage->finalize();
        $this->assertCount(2, $groups);

        $eng = null;
        foreach ($groups as $g) {
            if ($g->payload()['dept'] === 'Eng') {
                $eng = $g->payload();
            }
        }

        $this->assertNotNull($eng);
        $this->assertSame(300.0, (float) $eng['total_salary']);
        $this->assertEqualsWithDelta(150.0, $eng['avg_salary'], 0.01);
        $this->assertSame(2, $eng['headcount']);
    }

    // ── Min + Max ────────────────────────────────────────────────────────

    #[Test]
    public function groupByWithMinMax(): void
    {
        $stage = GroupByStage::byWith(['category'], [
            Min::ofAs('price', 'min_price'),
            Max::ofAs('price', 'max_price'),
        ]);

        $this->loadStage($stage, [
            ['category' => 'A', 'price' => 50],
            ['category' => 'A', 'price' => 10],
            ['category' => 'A', 'price' => 30],
        ]);

        $groups = $stage->finalize();
        $p      = $groups[0]->payload();

        $this->assertSame(10, $p['min_price']);
        $this->assertSame(50, $p['max_price']);
    }

    // ── Collect ──────────────────────────────────────────────────────────

    #[Test]
    public function collectAggregation(): void
    {
        $stage = GroupByStage::byWith(['user_id'], [Collect::of('tag')]);

        $this->loadStage($stage, [
            ['user_id' => 1, 'tag' => 'php'],
            ['user_id' => 1, 'tag' => 'oop'],
            ['user_id' => 2, 'tag' => 'python'],
        ]);

        $groups = $stage->finalize();
        $this->assertCount(2, $groups);
    }

    // ── Buffer management ────────────────────────────────────────────────

    #[Test]
    public function finalizeEmptiesBuffer(): void
    {
        $stage = GroupByStage::by('x');
        $stage->process($this->record(['x' => 'a']));
        $stage->finalize();

        $this->assertSame(0, $stage->bufferSize());
    }

    #[Test]
    public function emptyStageReturnsEmptyGroups(): void
    {
        $stage  = GroupByStage::by('x');
        $groups = $stage->finalize();

        $this->assertSame([], $groups);
    }

    // ── Validation ───────────────────────────────────────────────────────

    #[Test]
    public function noGroupKeysThrows(): void
    {
        $this->expectException(\KaririCode\DataFlow\Exception\StageException::class);
        new GroupByStage([]);
    }
}
