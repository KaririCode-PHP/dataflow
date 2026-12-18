<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core;

use KaririCode\DataFlow\Core\ImmutableRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\ImmutableRecord::class)]
final class ImmutableRecordTest extends TestCase
{
    #[Test]
    public function basicProperties(): void
    {
        $record = new ImmutableRecord(0, ['id' => 1]);

        self::assertSame(0, $record->index());
        self::assertSame(['id' => 1], $record->payload());
        self::assertSame([], $record->tags());
        self::assertFalse($record->isDeadLetter());
        self::assertNull($record->deadLetterReason());
    }

    #[Test]
    public function withPayloadProducesNewInstance(): void
    {
        $original = new ImmutableRecord(0, 'original');
        $mutated  = $original->withPayload('new');

        self::assertNotSame($original, $mutated);
        self::assertSame('original', $original->payload());
        self::assertSame('new', $mutated->payload());
        self::assertSame(0, $mutated->index()); // Index preserved
    }

    #[Test]
    public function withTagAppendsTag(): void
    {
        $record = (new ImmutableRecord(1, null))->withTag('enriched')->withTag('validated');

        self::assertSame(['enriched', 'validated'], $record->tags());
        self::assertTrue($record->hasTag('enriched'));
        self::assertFalse($record->hasTag('unknown'));
    }

    #[Test]
    public function withDeadLetterMarksRecord(): void
    {
        $record = (new ImmutableRecord(2, ['bad' => true]))->withDeadLetter('schema violation');

        self::assertTrue($record->isDeadLetter());
        self::assertSame('schema violation', $record->deadLetterReason());
        self::assertContains('dead-letter', $record->tags());
    }

    #[Test]
    public function originalUnaffectedByMutations(): void
    {
        $original = new ImmutableRecord(0, ['x' => 1]);
        $original->withPayload(['x' => 2]);
        $original->withTag('modified');
        $original->withDeadLetter('reason');

        self::assertSame(['x' => 1], $original->payload());
        self::assertSame([], $original->tags());
        self::assertFalse($original->isDeadLetter());
    }

    #[Test]
    public function nullPayloadIsAllowed(): void
    {
        $record = new ImmutableRecord(0, null);

        self::assertNull($record->payload());
    }
}
