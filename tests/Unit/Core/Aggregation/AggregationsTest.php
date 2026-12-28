<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Aggregation;

use KaririCode\DataFlow\Core\Aggregation\Avg;
use KaririCode\DataFlow\Core\Aggregation\Collect;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\First;
use KaririCode\DataFlow\Core\Aggregation\Last;
use KaririCode\DataFlow\Core\Aggregation\Max;
use KaririCode\DataFlow\Core\Aggregation\Min;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Avg::class)]
#[CoversClass(Collect::class)]
#[CoversClass(Count::class)]
#[CoversClass(First::class)]
#[CoversClass(Last::class)]
#[CoversClass(Max::class)]
#[CoversClass(Min::class)]
#[CoversClass(Sum::class)]
final class AggregationsTest extends TestCase
{
    #[Test]
    public function firstAndLastPreserveOrderAndExplicitNulls(): void
    {
        $first = First::of('value');
        $last = Last::ofAs('value', 'latest');
        self::assertSame('first_value', $first->outputField());
        self::assertSame('latest', $last->outputField());
        self::assertSame('value', $first->sourceField());
        self::assertSame('value', $last->sourceField());
        foreach ([null, 2, 3] as $value) {
            $first->accumulate($value);
            $last->accumulate($value);
        }
        self::assertNull($first->result());
        self::assertSame(3, $last->result());
        $last->accumulate(null);
        self::assertNull($last->result());
        $first->reset();
        $last->reset();
        $first->accumulate(4);
        $last->accumulate(5);
        self::assertSame(4, $first->result());
        self::assertSame(5, $last->result());
        self::assertSame('alias', First::ofAs('value', 'alias')->outputField());
        self::assertSame('last_value', Last::of('value')->outputField());
        self::assertSame('first_value', new First('value')->outputField());
        self::assertSame('last_value', new Last('value')->outputField());
    }

    #[Test]
    public function collectDistinguishesTypesAndResetsMembership(): void
    {
        $unique = Collect::uniqueOf('value');
        $all = Collect::ofAs('value', 'items');
        foreach ([null, 1, '1', 1, '1', 2] as $value) {
            $unique->accumulate($value);
            $all->accumulate($value);
        }
        self::assertSame([1, '1', 2], $unique->result());
        self::assertSame([1, '1', 1, '1', 2], $all->result());
        self::assertSame('value', $unique->sourceField());
        self::assertSame('unique_value', $unique->outputField());
        self::assertSame('items', $all->outputField());
        self::assertSame('all_value', new Collect('value')->outputField());
        $unique->reset();
        self::assertSame([], $unique->result());
        $unique->accumulate(1);
        self::assertSame([1], $unique->result());
    }

    #[Test]
    public function numericAggregationsIgnoreNonNumericValuesAndReset(): void
    {
        $sum = Sum::ofAs('amount', 'total');
        $avg = Avg::ofAs('amount', 'mean');
        foreach ([null, 'invalid', 2, '3', '1.5', '1e1', 0.5] as $value) {
            $sum->accumulate($value);
            $avg->accumulate($value);
        }
        self::assertSame(17.0, $sum->result());
        self::assertSame(3.4, $avg->result());
        self::assertSame('total', $sum->outputField());
        self::assertSame('mean', $avg->outputField());
        self::assertSame('amount', $sum->sourceField());
        self::assertSame('amount', $avg->sourceField());
        self::assertSame('sum_amount', new Sum('amount')->outputField());
        self::assertSame('avg_amount', new Avg('amount')->outputField());
        $sum->reset();
        $avg->reset();
        self::assertSame(0, $sum->result());
        self::assertNull($avg->result());
        $sum->accumulate('3');
        self::assertSame(3, $sum->result());
    }

    #[Test]
    public function extremaIgnoreNullsButCountKeepsEveryRecord(): void
    {
        $min = Min::ofAs('amount', 'low');
        $max = Max::ofAs('amount', 'high');
        $count = Count::as('records');
        foreach ([null, 4, 1, 9, 3] as $value) {
            $min->accumulate($value);
            $max->accumulate($value);
            $count->accumulate($value);
        }
        self::assertSame(1, $min->result());
        self::assertSame(9, $max->result());
        self::assertSame(5, $count->result());
        self::assertSame('low', $min->outputField());
        self::assertSame('high', $max->outputField());
        self::assertSame('records', $count->outputField());
        self::assertSame('min_amount', new Min('amount')->outputField());
        self::assertSame('max_amount', new Max('amount')->outputField());
        self::assertNull($count->sourceField());
        $min->reset();
        $max->reset();
        $count->reset();
        self::assertNull($min->result());
        self::assertNull($max->result());
        self::assertSame(0, $count->result());
    }
}
