<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Resilience;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Resilience\DeadLetterQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Resilience\DeadLetterQueue::class)]
final class ResilienceTest extends TestCase
{
    // ── DeadLetterQueue ──────────────────────────────────────────────────

    #[Test]
    public function dlqAcceptsAndCountsRecords(): void
    {
        $dlq = new DeadLetterQueue();
        $r1  = (new ImmutableRecord(0, 'a'))->withDeadLetter('reason-a');
        $r2  = (new ImmutableRecord(1, 'b'))->withDeadLetter('reason-b');

        $dlq->push($r1);
        $dlq->push($r2);

        self::assertSame(2, $dlq->count());
        self::assertFalse($dlq->isEmpty());
        self::assertSame([$r1, $r2], $dlq->all());
    }

    #[Test]
    public function dlqRespectsCapacity(): void
    {
        $dlq = new DeadLetterQueue(capacity: 2);
        $dlq->push((new ImmutableRecord(0, 'a'))->withDeadLetter('r'));
        $dlq->push((new ImmutableRecord(1, 'b'))->withDeadLetter('r'));
        $dlq->push((new ImmutableRecord(2, 'c'))->withDeadLetter('r')); // counted, not retained

        self::assertSame(3, $dlq->count());
        self::assertSame(2, $dlq->retainedCount());
        self::assertSame(1, $dlq->droppedCount());
        self::assertCount(2, $dlq->all());
        self::assertTrue($dlq->isFull());
    }

    #[Test]
    public function dlqGroupsByReason(): void
    {
        $dlq = new DeadLetterQueue();
        $dlq->push((new ImmutableRecord(0, 'a'))->withDeadLetter('schema violation'));
        $dlq->push((new ImmutableRecord(1, 'b'))->withDeadLetter('schema violation'));
        $dlq->push((new ImmutableRecord(2, 'c'))->withDeadLetter('missing id'));

        $grouped = $dlq->groupByReason();
        self::assertCount(2, $grouped['schema violation']);
        self::assertCount(1, $grouped['missing id']);
    }
}
