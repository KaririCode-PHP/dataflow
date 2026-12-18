<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Sink;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BranchSinkTest extends TestCase
{
    private function record(array $payload, bool $deadLetter = false): ImmutableRecord
    {
        $r = new ImmutableRecord(0, $payload);
        return $deadLetter ? $r->withDeadLetter('test') : $r;
    }

    #[Test]
    public function validInvalidRouting(): void
    {
        $valid   = new ArraySink();
        $invalid = new ArraySink();
        $sink    = BranchSink::validInvalid($valid, $invalid);

        $sink->open();
        $sink->write($this->record(['name' => 'Alice']));
        $sink->write($this->record(['name' => 'Bob'], deadLetter: true));
        $sink->flush();
        $sink->close();

        $this->assertCount(1, $valid->records());
        $this->assertCount(1, $invalid->records());
        $this->assertSame('Alice', $valid->records()[0]->payload()['name']);
    }

    #[Test]
    public function customPredicateRouting(): void
    {
        $brSink = new ArraySink();
        $usSink = new ArraySink();

        $sink = BranchSink::pairs([
            [fn($r) => ($r->payload()['country'] ?? '') === 'BR', $brSink],
            [fn($r) => true, $usSink],
        ]);

        $sink->open();
        $sink->write($this->record(['country' => 'BR']));
        $sink->write($this->record(['country' => 'US']));
        $sink->close();

        $this->assertCount(1, $brSink->records());
        $this->assertCount(1, $usSink->records());
    }

    #[Test]
    public function noMatchingPredicateThrows(): void
    {
        $sink = BranchSink::pairs([
            [fn($r) => false, new ArraySink()],
        ]);

        $sink->open();
        $this->expectException(SinkException::class);
        $sink->write($this->record(['x' => 1]));
    }

    #[Test]
    public function addBranchChaining(): void
    {
        $a    = new ArraySink();
        $b    = new ArraySink();
        $sink = BranchSink::pairs([[fn($r) => ($r->payload()['v'] ?? 0) > 5, $a]])
            ->addBranch(fn($r) => true, $b);

        $sink->open();
        $sink->write($this->record(['v' => 10]));
        $sink->write($this->record(['v' => 2]));
        $sink->close();

        $this->assertCount(1, $a->records());
        $this->assertCount(1, $b->records());
    }

    #[Test]
    public function branchSinkName(): void
    {
        $sink = BranchSink::validInvalid(new ArraySink(), new ArraySink());
        $this->assertSame('branch', $sink->name());
    }
}
