<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Sink;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Sink\ArraySink;
use KaririCode\DataFlow\Sink\CsvSink;
use KaririCode\DataFlow\Sink\JsonSink;
use KaririCode\DataFlow\Sink\NullSink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Sink\ArraySink::class)]
#[CoversClass(\KaririCode\DataFlow\Sink\NullSink::class)]
#[CoversClass(\KaririCode\DataFlow\Sink\CsvSink::class)]
#[CoversClass(\KaririCode\DataFlow\Sink\JsonSink::class)]
final class SinkTest extends TestCase
{
    // ── ArraySink ────────────────────────────────────────────────────────

    public function testArraySinkCollectsRecords(): void
    {
        $sink = new ArraySink();
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['id' => 1]));
        $sink->write(new ImmutableRecord(1, ['id' => 2]));
        $sink->flush();

        self::assertCount(2, $sink->records());
        self::assertSame([['id' => 1], ['id' => 2]], $sink->payloads());
        self::assertSame(2, $sink->writtenCount());
    }

    public function testArraySinkResetOnOpen(): void
    {
        $sink = new ArraySink();
        $sink->open();
        $sink->write(new ImmutableRecord(0, 'old'));
        $sink->open(); // Re-open resets state
        self::assertSame([], $sink->records());
    }

    // ── NullSink ─────────────────────────────────────────────────────────

    public function testNullSinkCountsWithoutStoring(): void
    {
        $sink = new NullSink();
        $sink->open();
        $sink->write(new ImmutableRecord(0, 'x'));
        $sink->write(new ImmutableRecord(1, 'y'));
        $sink->flush();

        self::assertSame(2, $sink->writtenCount());
    }

    // ── CsvSink ──────────────────────────────────────────────────────────

    public function testCsvSinkWritesHeadersAndRows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv_sink_');

        try {
            $sink = new CsvSink($path);
            $sink->open();
            $sink->write(new ImmutableRecord(0, ['id' => '1', 'name' => 'Alice']));
            $sink->write(new ImmutableRecord(1, ['id' => '2', 'name' => 'Bob']));
            $sink->close();

            $content = file_get_contents($path);
            self::assertStringContainsString('id,name', $content);
            self::assertStringContainsString('1,Alice', $content);
            self::assertStringContainsString('2,Bob', $content);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    // ── JsonSink ─────────────────────────────────────────────────────────

    public function testJsonSinkWritesJsonlFormat(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'json_sink_');

        try {
            $sink = new JsonSink($path);
            $sink->open();
            $sink->write(new ImmutableRecord(0, ['id' => 1, 'name' => 'Alice']));
            $sink->write(new ImmutableRecord(1, ['id' => 2, 'name' => 'Bob']));
            $sink->close();

            $lines = array_filter(explode("\n", file_get_contents($path)));
            self::assertCount(2, $lines);

            $first = json_decode(array_values($lines)[0], true);
            self::assertSame(['id' => 1, 'name' => 'Alice'], $first);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }
}
