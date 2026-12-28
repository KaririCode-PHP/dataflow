<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\OutputFile;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Tests\Fixture\LimitedDisk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A disk that fills up in the middle of a row, and the run that goes on once there is space.
 *
 * Ten rows of 8 bytes (CSV) or 24 bytes (JSON Lines) each.
 */
#[CoversClass(CsvSink::class)]
#[CoversClass(JsonSink::class)]
#[CoversClass(OutputFile::class)]
#[Group('fail-closed')]
final class FullDiskTest extends TestCase
{
    private const int ROWS = 10;

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/df-disk-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        LimitedDisk::register(\PHP_INT_MAX);
    }

    protected function tearDown(): void
    {
        LimitedDisk::unregister();
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /** @return iterable<string, array{\Closure(string): Sink, int, int}> */
    public static function sinks(): iterable
    {
        $csv  = static fn(string $path): Sink => new CsvSink($path);
        $json = static fn(string $path): Sink => new JsonSink($path);

        foreach ([1, 3] as $batch) {
            // the disk fills up in the middle of a row, after the first checkpoint
            yield "CSV, batch of {$batch}" => [$csv, $batch, 60];
            yield "JSON Lines, batch of {$batch}" => [$json, $batch, 100];
        }
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function aRowThatDoesNotFitFailsTheRunAndLeavesNoCutLine(\Closure $sink, int $batch, int $capacity): void
    {
        LimitedDisk::$capacity = $capacity;

        $this->failsOnAFullDisk($sink('limited://' . $this->path()), $batch);

        self::assertStringEndsWith("\n", $this->content());
        self::assertSame(substr_count($this->content(), 'xxxxx'), count($this->ids()));
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function theLastRowOfARunIsNotReportedAsWrittenWhenItIsCut(\Closure $sink): void
    {
        DataFlow::pipeline()->from(new ArraySource(self::rows()))->into($sink($this->path()))->run();
        LimitedDisk::$capacity = strlen($this->content()) - 1;

        $this->failsOnAFullDisk($sink('limited://' . $this->path()), batch: 100);
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function theNextRunWritesEveryRowOnceThereIsSpace(\Closure $sink, int $batch, int $capacity): void
    {
        $file = $sink('limited://' . $this->path());
        LimitedDisk::$capacity = $capacity;
        $this->failsOnAFullDisk($file, $batch);

        LimitedDisk::$capacity = \PHP_INT_MAX;
        $result = $this->execute($file, $batch);

        self::assertGreaterThanOrEqual(0, $result->resumedFromIndex);
        self::assertSame(range(0, self::ROWS - 1), $this->ids());
        self::assertSame(0, substr_count($this->content(), 'id,text', 1), 'the header is written once');
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function aCutLineThatCouldNotBeRemovedIsRemovedByTheNextRun(\Closure $sink, int $batch, int $capacity): void
    {
        $file = $sink('limited://' . $this->path());
        LimitedDisk::$capacity  = $capacity;
        LimitedDisk::$truncates = false;
        $this->failsOnAFullDisk($file, $batch);
        self::assertSame($capacity, strlen($this->content()));

        LimitedDisk::$capacity  = \PHP_INT_MAX;
        LimitedDisk::$truncates = true;
        $this->execute($file, $batch);

        self::assertSame(range(0, self::ROWS - 1), array_values(array_unique($this->ids())));
        self::assertSame(count($this->ids()), substr_count($this->content(), 'xxxxx'), 'every line is whole');
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function aCutLineThatStaysInTheWayStopsTheResumedRun(\Closure $sink, int $batch, int $capacity): void
    {
        $file = $sink('limited://' . $this->path());
        LimitedDisk::$capacity  = $capacity;
        LimitedDisk::$truncates = false;
        $this->failsOnAFullDisk($file, $batch);

        LimitedDisk::$capacity = \PHP_INT_MAX;

        $this->expectException(SinkIoFailedException::class);
        $this->execute($file, $batch);
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function aSecondFlushAfterAFailedOneWritesTheRowsOnce(\Closure $sink, int $batch, int $capacity): void
    {
        $file = $sink('limited://' . $this->path());
        $file->open();
        foreach (self::rows() as $index => $row) {
            $file->write(new ImmutableRecord($index, $row));
        }

        LimitedDisk::$capacity = $capacity;
        try {
            $file->flush();
            self::fail('the rows do not fit');
        } catch (SinkIoFailedException) {
            self::assertSame(0, $file->writtenCount());
        }

        LimitedDisk::$capacity = \PHP_INT_MAX;
        $file->close();

        self::assertSame(range(0, self::ROWS - 1), $this->ids());
        self::assertSame(self::ROWS, $file->writtenCount());
        self::assertStringNotContainsString("\0", $this->content());
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinks')]
    #[Test]
    public function aFlushThatTheDiskRefusesFailsTheRunBeforeTheCheckpoint(\Closure $sink, int $batch): void
    {
        LimitedDisk::$flushes = false;

        $this->failsOnAFullDisk($sink('limited://' . $this->path()), $batch);

        self::assertFalse((new Checkpoint('job', $this->dir))->hasCheckpoint());
    }

    private function failsOnAFullDisk(Sink $sink, int $batch): void
    {
        try {
            $this->execute($sink, $batch);
            self::fail('a row that was not written must fail the run');
        } catch (SinkIoFailedException $e) {
            self::assertSame($sink->name(), $e->sinkName);
        }
    }

    private function execute(Sink $sink, int $batch): PipelineResult
    {
        return DataFlow::pipeline()->from(new ArraySource(self::rows()))
            ->withBatchSize($batch)->withCheckpoint(new Checkpoint('job', $this->dir))->into($sink)->run();
    }

    /** @return list<int> */
    private function ids(): array
    {
        preg_match_all('/^(?:\{"id":)?(\d+),/m', $this->content(), $match);

        return array_map(intval(...), $match[1]);
    }

    /** @return list<array{id: int, text: string}> */
    private static function rows(): array
    {
        return array_map(static fn(int $id): array => ['id' => $id, 'text' => 'xxxxx'], range(0, self::ROWS - 1));
    }

    private function path(): string
    {
        return $this->dir . '/out';
    }

    private function content(): string
    {
        return (string) file_get_contents($this->path());
    }
}
