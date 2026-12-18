<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Source;

use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Exception\SourceException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Source\ArraySource::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Source\GeneratorSource::class)]
#[CoversClass(\KaririCode\DataFlow\Core\Source\CsvSource::class)]
final class SourceTest extends TestCase
{
    // ── ArraySource ──────────────────────────────────────────────────────

    #[Test]
    public function arraySourceEmitsAllRecords(): void
    {
        $data   = [['id' => 1], ['id' => 2], ['id' => 3]];
        $source = new ArraySource($data);
        $source->open();

        $records = [];
        foreach ($source->cursor() as $record) {
            $records[] = $record->payload();
        }

        self::assertSame($data, $records);
        self::assertSame(3, $source->count());
    }

    #[Test]
    public function arraySourceIndicesAreSequential(): void
    {
        $source = new ArraySource([['a' => 1], ['a' => 2]]);
        $source->open();

        $indices = [];
        foreach ($source->cursor() as $record) {
            $indices[] = $record->index();
        }

        self::assertSame([0, 1], $indices);
    }

    #[Test]
    public function emptyArraySourceProducesNoCursor(): void
    {
        $source = new ArraySource([]);
        $source->open();

        $records = [];
        foreach ($source->cursor() as $record) {
            $records[] = $record;
        }

        self::assertSame([], $records);
        self::assertSame(0, $source->count());
    }

    // ── GeneratorSource ──────────────────────────────────────────────────

    #[Test]
    public function generatorSourceEmitsFromFactory(): void
    {
        $source = new GeneratorSource(function (): \Generator {
            yield ['n' => 1];
            yield ['n' => 2];
        });

        $source->open();
        $records = [];
        foreach ($source->cursor() as $record) {
            $records[] = $record->payload();
        }

        self::assertSame([['n' => 1], ['n' => 2]], $records);
        self::assertNull($source->count());
    }

    // ── CsvSource ────────────────────────────────────────────────────────

    #[Test]
    public function csvSourceReadsHeadersAndRows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv_test_');
        file_put_contents($path, "id,name,email\n1,Alice,alice@test.com\n2,Bob,bob@test.com\n");

        try {
            $source = new CsvSource($path);
            $source->open();

            $rows = [];
            foreach ($source->cursor() as $record) {
                $rows[] = $record->payload();
            }

            self::assertCount(2, $rows);
            self::assertSame(['id' => '1', 'name' => 'Alice', 'email' => 'alice@test.com'], $rows[0]);
            self::assertSame(['id' => '2', 'name' => 'Bob', 'email' => 'bob@test.com'], $rows[1]);
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function csvSourceThrowsForMissingFile(): void
    {
        $this->expectException(SourceException::class);

        $source = new CsvSource('/nonexistent/path.csv');
        $source->open();
    }

    #[Test]
    public function csvSourceWithoutHeaders(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv_noheader_');
        file_put_contents($path, "1,Alice\n2,Bob\n");

        try {
            $source = new CsvSource($path, new CsvDialect(header: false));
            $source->open();

            $rows = [];
            foreach ($source->cursor() as $record) {
                $rows[] = $record->payload();
            }

            self::assertSame(['1', 'Alice'], $rows[0]);
            self::assertSame(['2', 'Bob'], $rows[1]);
        } finally {
            unlink($path);
        }
    }
}
