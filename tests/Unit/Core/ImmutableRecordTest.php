<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core;

use KaririCode\DataFlow\Core\ImmutableRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\ImmutableRecord::class)]
final class ImmutableRecordTest extends TestCase
{
    public function testBasicProperties(): void
    {
        $record = new ImmutableRecord(0, ['id' => 1]);

        self::assertSame(0, $record->index());
        self::assertSame(['id' => 1], $record->payload());
        self::assertSame([], $record->tags());
        self::assertFalse($record->isDeadLetter());
        self::assertNull($record->deadLetterReason());
    }

    public function testWithPayloadProducesNewInstance(): void
    {
        $original = new ImmutableRecord(0, 'original');
        $mutated  = $original->withPayload('new');

        self::assertNotSame($original, $mutated);
        self::assertSame('original', $original->payload());
        self::assertSame('new', $mutated->payload());
        self::assertSame(0, $mutated->index()); // Index preserved
    }

    public function testWithTagAppendsTag(): void
    {
        $record = (new ImmutableRecord(1, null))->withTag('enriched')->withTag('validated');

        self::assertSame(['enriched', 'validated'], $record->tags());
        self::assertTrue($record->hasTag('enriched'));
        self::assertFalse($record->hasTag('unknown'));
    }

    public function testWithDeadLetterMarksRecord(): void
    {
        $record = (new ImmutableRecord(2, ['bad' => true]))->withDeadLetter('schema violation');

        self::assertTrue($record->isDeadLetter());
        self::assertSame('schema violation', $record->deadLetterReason());
        self::assertContains('dead-letter', $record->tags());
    }

    public function testOriginalUnaffectedByMutations(): void
    {
        $original = new ImmutableRecord(0, ['x' => 1]);
        $original->withPayload(['x' => 2]);
        $original->withTag('modified');
        $original->withDeadLetter('reason');

        self::assertSame(['x' => 1], $original->payload());
        self::assertSame([], $original->tags());
        self::assertFalse($original->isDeadLetter());
    }

    public function testNullPayloadIsAllowed(): void
    {
        $record = new ImmutableRecord(0, null);

        self::assertNull($record->payload());
    }
}
