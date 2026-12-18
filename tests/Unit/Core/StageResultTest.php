<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\StageOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\StageResult::class)]
final class StageResultTest extends TestCase
{
    private ImmutableRecord $record;

    protected function setUp(): void
    {
        $this->record = new ImmutableRecord(0, ['key' => 'value']);
    }

    #[Test]
    public function continueFactory(): void
    {
        $result = StageResult::continue($this->record);

        self::assertSame(StageOutcome::Continue, $result->outcome);
        self::assertSame($this->record, $result->record);
        self::assertNull($result->reason);
        self::assertTrue($result->isContinue());
        self::assertFalse($result->isTerminal());
        self::assertFalse($result->isDropped());
    }

    #[Test]
    public function skipFactory(): void
    {
        $result = StageResult::skip($this->record, 'filtered');

        self::assertSame(StageOutcome::Skip, $result->outcome);
        self::assertSame('filtered', $result->reason);
        self::assertFalse($result->isContinue());
        self::assertTrue($result->isDropped());
    }

    #[Test]
    public function deadLetterFactory(): void
    {
        $result = StageResult::deadLetter($this->record, 'schema error');

        self::assertSame(StageOutcome::DeadLetter, $result->outcome);
        self::assertSame('schema error', $result->reason);
        self::assertTrue($result->record->isDeadLetter());
        self::assertSame('schema error', $result->record->deadLetterReason());
        self::assertTrue($result->isDropped());
    }

    #[Test]
    public function stopFactory(): void
    {
        $result = StageResult::stop($this->record);

        self::assertSame(StageOutcome::Stop, $result->outcome);
        self::assertTrue($result->isTerminal());
    }
}
