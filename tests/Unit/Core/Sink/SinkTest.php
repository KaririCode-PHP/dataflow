<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Sink;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\NullSink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Sink\ArraySink::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Sink\NullSink::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Sink\CsvSink::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Sink\JsonSink::class)]
final class SinkTest extends TestCase
{
    // ── ArraySink ────────────────────────────────────────────────────────

    #[Test]
    public function arraySinkCollectsRecords(): void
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

    #[Test]
    public function arraySinkResetOnOpen(): void
    {
        $sink = new ArraySink();
        $sink->open();
        $sink->write(new ImmutableRecord(0, 'old'));
        $sink->open(); // Re-open resets state
        self::assertSame([], $sink->records());
    }

    // ── NullSink ─────────────────────────────────────────────────────────

    #[Test]
    public function nullSinkCountsWithoutStoring(): void
    {
        $sink = new NullSink();
        $sink->open();
        $sink->write(new ImmutableRecord(0, 'x'));
        $sink->write(new ImmutableRecord(1, 'y'));
        $sink->flush();

        self::assertSame(2, $sink->writtenCount());
    }

    // ── CsvSink ──────────────────────────────────────────────────────────

    #[Test]
    public function csvSinkWritesHeadersAndRows(): void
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

    #[Test]
    public function jsonSinkWritesJsonlFormat(): void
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

    #[Test]
    public function jsonSinkLifecyclePreservesAppendAndIgnoreSemantics(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'json_sink_');
        try {
            file_put_contents($path, "{\"id\":1}\n");
            $append = new JsonSink($path, saveMode: \KaririCode\DataFlow\Enum\SaveMode::Append);
            self::assertFalse($append->isOpen());
            self::assertSame('json:' . basename($path), $append->name());
            $append->open();
            self::assertTrue($append->isOpen());
            $append->flush();
            $append->write(new ImmutableRecord(1, ['id' => 2]));
            $append->flush();
            self::assertSame(1, $append->writtenCount());
            $append->close();
            $append->close();
            self::assertFalse($append->isOpen());

            $ignore = new JsonSink($path, saveMode: \KaririCode\DataFlow\Enum\SaveMode::IgnoreIfExists);
            $ignore->open();
            self::assertTrue($ignore->isOpen());
            $ignore->write(new ImmutableRecord(2, ['id' => 3]));
            $ignore->close();
            self::assertSame(0, $ignore->writtenCount());
            self::assertSame("{\"id\":1}\n{\"id\":2}\n", file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function memoryAndNullSinkExposeTheLifecycleContract(): void
    {
        $array = new ArraySink();
        $null = new NullSink();
        self::assertSame('array', $array->name());
        self::assertSame('null', $null->name());
        $array->open();
        $null->open();
        $array->write(new ImmutableRecord(0, 'record'));
        $null->write(new ImmutableRecord(0, 'record'));
        $array->close();
        $null->close();
        self::assertSame(['record'], $array->payloads());
        self::assertSame(1, $null->writtenCount());
    }
}
