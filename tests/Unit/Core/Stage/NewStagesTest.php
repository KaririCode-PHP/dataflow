<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Stage;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\RenameStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use KaririCode\DataFlow\Core\Stage\SortStage;
use PHPUnit\Framework\TestCase;

final class NewStagesTest extends TestCase
{
    private function record(array $payload, int $index = 0): ImmutableRecord
    {
        return new ImmutableRecord($index, $payload);
    }

    // ── SelectStage ──────────────────────────────────────────────────────

    public function testSelectRetainsOnlyDeclaredFields(): void
    {
        $stage  = SelectStage::fields('name', 'email');
        $result = $stage->process($this->record(['name' => 'Alice', 'email' => 'a@x.com', 'age' => 30]));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame(['name' => 'Alice', 'email' => 'a@x.com'], $result->record->payload());
    }

    public function testSelectPassesThroughNonArrayPayload(): void
    {
        $stage  = SelectStage::fields('x');
        $result = $stage->process(new ImmutableRecord(0, 'raw-string'));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame('raw-string', $result->record->payload());
    }

    // ── DropStage ────────────────────────────────────────────────────────

    public function testDropRemovesDeclaredFields(): void
    {
        $stage  = DropStage::fields('password', 'token');
        $result = $stage->process($this->record(['name' => 'Alice', 'password' => 'secret', 'token' => 'abc']));

        $this->assertSame(['name' => 'Alice'], $result->record->payload());
    }

    public function testDropIgnoresMissingFields(): void
    {
        $stage  = DropStage::fields('nonexistent');
        $result = $stage->process($this->record(['name' => 'Alice']));

        $this->assertSame(['name' => 'Alice'], $result->record->payload());
    }

    // ── RenameStage ──────────────────────────────────────────────────────

    public function testRenameRenamesFields(): void
    {
        $stage  = RenameStage::map(['first_name' => 'name', 'email_address' => 'email']);
        $result = $stage->process($this->record(['first_name' => 'Alice', 'email_address' => 'a@x.com']));

        $this->assertSame(['name' => 'Alice', 'email' => 'a@x.com'], $result->record->payload());
    }

    public function testRenamePreservesUnmappedFields(): void
    {
        $stage  = RenameStage::map(['old' => 'new']);
        $result = $stage->process($this->record(['old' => 'v', 'keep' => 'me']));

        $this->assertArrayHasKey('new', $result->record->payload());
        $this->assertArrayHasKey('keep', $result->record->payload());
        $this->assertArrayNotHasKey('old', $result->record->payload());
    }

    // ── FlatMapStage ─────────────────────────────────────────────────────

    public function testFlatMapExpandsOneToMany(): void
    {
        $stage = new FlatMapStage(fn($p) => [
            ['id' => $p['id'], 'tag' => 'a'],
            ['id' => $p['id'], 'tag' => 'b'],
        ]);

        $expanded = $stage->expand($this->record(['id' => 1]));

        $this->assertCount(2, $expanded);
        $this->assertSame('a', $expanded[0]->payload()['tag']);
        $this->assertSame('b', $expanded[1]->payload()['tag']);
    }

    public function testFlatMapEmptyExpansionFiltersTheRecord(): void
    {
        $stage = new FlatMapStage(fn($p) => []);

        $this->assertSame([], $stage->expand($this->record(['x' => 1])));
    }

    public function testFlatMapProcessRefusesToTruncateExpansion(): void
    {
        $this->expectException(\KaririCode\DataFlow\Exception\StageException::class);
        $this->expectExceptionCode(5112);

        (new FlatMapStage(fn($p) => [$p, $p]))->process($this->record(['x' => 1]));
    }

    // ── LimitStage ───────────────────────────────────────────────────────

    public function testLimitAllowsUpToN(): void
    {
        $stage = new LimitStage(3);

        for ($i = 0; $i < 3; $i++) {
            $result = $stage->process($this->record(['i' => $i], $i));
            $this->assertSame(StageOutcome::Continue, $result->outcome);
        }
    }

    public function testLimitStopsAtNPlusOne(): void
    {
        $stage = new LimitStage(2);
        $stage->process($this->record([], 0));
        $stage->process($this->record([], 1));

        $result = $stage->process($this->record([], 2));
        $this->assertSame(StageOutcome::Stop, $result->outcome);
    }

    public function testLimitInvalidThrows(): void
    {
        $this->expectException(\KaririCode\DataFlow\Exception\StageException::class);
        new LimitStage(0);
    }

    // ── SortStage ────────────────────────────────────────────────────────

    public function testSortAscending(): void
    {
        $stage   = SortStage::by('score');
        $records = [
            $this->record(['score' => 30], 0),
            $this->record(['score' => 10], 1),
            $this->record(['score' => 20], 2),
        ];

        foreach ($records as $r) {
            $stage->process($r);
        }

        $sorted = $stage->finalize();
        $this->assertSame([10, 20, 30], array_map(fn($r) => $r->payload()['score'], $sorted));
    }

    public function testSortDescending(): void
    {
        $stage   = SortStage::byDesc('name');
        $records = [
            $this->record(['name' => 'Alice'], 0),
            $this->record(['name' => 'Charlie'], 1),
            $this->record(['name' => 'Bob'], 2),
        ];

        foreach ($records as $r) {
            $stage->process($r);
        }

        $sorted = $stage->finalize();
        $this->assertSame(
            ['Charlie', 'Bob', 'Alice'],
            array_map(fn($r) => $r->payload()['name'], $sorted),
        );
    }

    public function testSortClearsBuffer(): void
    {
        $stage = SortStage::by('x');
        $stage->process($this->record(['x' => 1]));
        $stage->finalize();

        $this->assertSame(0, $stage->bufferSize());
    }
}
