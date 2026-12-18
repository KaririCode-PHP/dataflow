<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Stage;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\EnrichStage;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\TapStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Stage\FilterStage::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Stage\MapStage::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Stage\ValidateStage::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Stage\EnrichStage::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Stage\DeduplicateStage::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Stage\TapStage::class)]
final class StageTest extends TestCase
{
    // ── FilterStage ──────────────────────────────────────────────────────

    #[Test]
    public function filterPassesMatchingRecord(): void
    {
        $stage  = new FilterStage(fn($p): bool => $p['active']);
        $record = new ImmutableRecord(0, ['active' => true]);

        $result = $stage->process($record);

        self::assertSame(StageOutcome::Continue, $result->outcome);
    }

    #[Test]
    public function filterDropsNonMatchingRecord(): void
    {
        $stage  = new FilterStage(fn($p): bool => $p['active']);
        $record = new ImmutableRecord(0, ['active' => false]);

        $result = $stage->process($record);

        self::assertSame(StageOutcome::Skip, $result->outcome);
        self::assertSame('filtered by predicate', $result->reason);
    }

    #[Test]
    public function filterHasCustomName(): void
    {
        $stage = new FilterStage(fn($p): bool => true, 'my-filter');
        self::assertSame('my-filter', $stage->name());
    }

    // ── MapStage ─────────────────────────────────────────────────────────

    #[Test]
    public function mapTransformsPayload(): void
    {
        $stage  = new MapStage(fn(array $p): array => [...$p, 'email' => strtolower($p['email'])]);
        $record = new ImmutableRecord(0, ['email' => 'TEST@EXAMPLE.COM']);

        $result = $stage->process($record);

        self::assertSame(StageOutcome::Continue, $result->outcome);
        self::assertSame('test@example.com', $result->record->payload()['email']);
    }

    #[Test]
    public function mapOriginalRecordUnchanged(): void
    {
        $stage    = new MapStage(fn($p): array => ['new' => true]);
        $original = new ImmutableRecord(0, ['old' => true]);
        $result   = $stage->process($original);

        self::assertSame(['old' => true], $original->payload());
        self::assertSame(['new' => true], $result->record->payload());
    }

    // ── ValidateStage ────────────────────────────────────────────────────

    #[Test]
    public function validateContinuesOnSuccess(): void
    {
        $stage  = new ValidateStage(fn($p): bool => isset($p['id']));
        $record = new ImmutableRecord(0, ['id' => 1]);

        $result = $stage->process($record);

        self::assertSame(StageOutcome::Continue, $result->outcome);
    }

    #[Test]
    public function validateDeadLettersOnFailure(): void
    {
        $stage  = new ValidateStage(fn($p): bool => isset($p['id']), ErrorPolicy::DeadLetter);
        $record = new ImmutableRecord(0, ['name' => 'no-id']);

        $result = $stage->process($record);

        self::assertSame(StageOutcome::DeadLetter, $result->outcome);
        self::assertTrue($result->record->isDeadLetter());
    }

    #[Test]
    public function validateSkipsOnFailureWhenPolicyIsSkip(): void
    {
        $stage  = new ValidateStage(fn($p): bool => false, ErrorPolicy::Skip);
        $record = new ImmutableRecord(0, []);

        $result = $stage->process($record);

        self::assertSame(StageOutcome::Skip, $result->outcome);
    }

    // ── EnrichStage ──────────────────────────────────────────────────────

    #[Test]
    public function enrichMergesExtraData(): void
    {
        $stage  = new EnrichStage(fn($p): array => ['country_name' => 'Brazil']);
        $record = new ImmutableRecord(0, ['country_code' => 'BR']);

        $result = $stage->process($record);

        $payload = $result->record->payload();
        self::assertSame('BR', $payload['country_code']);
        self::assertSame('Brazil', $payload['country_name']);
    }

    // ── DeduplicateStage ─────────────────────────────────────────────────

    #[Test]
    public function deduplicatePassesUniqueRecords(): void
    {
        $stage = new DeduplicateStage(fn($p): string => $p['id']);

        $r1 = $stage->process(new ImmutableRecord(0, ['id' => 'a']));
        $r2 = $stage->process(new ImmutableRecord(1, ['id' => 'b']));

        self::assertSame(StageOutcome::Continue, $r1->outcome);
        self::assertSame(StageOutcome::Continue, $r2->outcome);
        self::assertSame(2, $stage->seenCount());
    }

    #[Test]
    public function deduplicateDropsDuplicates(): void
    {
        $stage = new DeduplicateStage(fn($p): string => $p['id']);

        $stage->process(new ImmutableRecord(0, ['id' => 'x']));
        $result = $stage->process(new ImmutableRecord(1, ['id' => 'x']));

        self::assertSame(StageOutcome::Skip, $result->outcome);
        self::assertStringContainsString('duplicate', $result->reason);
    }

    // ── TapStage ─────────────────────────────────────────────────────────

    #[Test]
    public function tapDoesNotMutateRecord(): void
    {
        $tapped = [];
        $stage  = new TapStage(function (object $r) use (&$tapped): void {
            $tapped[] = $r->index();
        });

        $record = new ImmutableRecord(5, 'payload');
        $result = $stage->process($record);

        self::assertSame(StageOutcome::Continue, $result->outcome);
        self::assertSame($record, $result->record);
        self::assertSame([5], $tapped);
    }
}
