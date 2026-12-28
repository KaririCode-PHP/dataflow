<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\StageFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A run that resumes from a checkpoint keeps the rows the first run wrote.
 *
 * Every first run reads six rows, two per batch, and stops at the fourth:
 * the checkpoint is at row 1, and row 2 is written after it.
 */
#[CoversClass(BatchPipeline::class)]
#[CoversClass(PipelineDefinition::class)]
#[CoversClass(BranchSink::class)]
#[CoversClass(CsvSink::class)]
#[CoversClass(JsonSink::class)]
#[CoversClass(XmlSink::class)]
final class CheckpointResumeTest extends TestCase
{
    private const string ROWS_WITH_THE_THIRD_REPEATED = "0\n1\n2\n2\n3\n4\n5\n";

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/df-resume-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /** @return iterable<string, array{SaveMode}> */
    public static function modesThatWriteANewFile(): iterable
    {
        foreach (SaveMode::cases() as $mode) {
            yield $mode->name => [$mode];
        }
    }

    #[DataProvider('modesThatWriteANewFile')]
    #[Test]
    public function aResumedRunAppendsToTheCsvFileOfTheFirstRun(SaveMode $mode): void
    {
        $sink = fn(): CsvSink => new CsvSink($this->path('out.csv'), $mode);

        $this->interrupted($sink());
        $result = $this->completed($sink());

        self::assertSame(1, $result->resumedFromIndex);
        self::assertSame("n\n" . self::ROWS_WITH_THE_THIRD_REPEATED, $this->read('out.csv'));
        self::assertSame(4, $result->writtenCount);
    }

    #[DataProvider('modesThatWriteANewFile')]
    #[Test]
    public function aResumedRunAppendsToTheJsonFileOfTheFirstRun(SaveMode $mode): void
    {
        $sink = fn(): JsonSink => new JsonSink($this->path('out.jsonl'), saveMode: $mode);

        $this->interrupted($sink());
        $this->completed($sink());

        self::assertSame(self::ROWS_WITH_THE_THIRD_REPEATED, preg_replace('/\{"n":(\d)\}/', '$1', $this->read('out.jsonl')));
    }

    #[Test]
    public function aResumedRunAppendsToACsvFileWithoutAHeader(): void
    {
        $sink = fn(): CsvSink => new CsvSink($this->path('out.csv'), dialect: new CsvDialect(header: false));

        $this->interrupted($sink());
        $this->completed($sink());

        self::assertSame(self::ROWS_WITH_THE_THIRD_REPEATED, $this->read('out.csv'));
    }

    #[Test]
    public function aResumedRunAppendsToTheFileOfEveryBranch(): void
    {
        $sink = fn(): BranchSink => BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] % 2 === 0, new CsvSink($this->path('even.csv'))],
            [static fn(DataRecord $r): bool => $r->payload()['n'] === 1, new ArraySink()],
            [static fn(DataRecord $r): bool => true, new JsonSink($this->path('odd.jsonl'))],
        ]);

        $this->interrupted($sink());
        $this->completed($sink());

        self::assertSame("n\n0\n2\n2\n4\n", $this->read('even.csv'));
        self::assertSame("{\"n\":3}\n{\"n\":5}\n", $this->read('odd.jsonl'));
    }

    #[Test]
    public function aSecondInterruptionKeepsWhatBothRunsWrote(): void
    {
        $sink = new CsvSink($this->path('out.csv'));

        $this->interrupted($sink);
        $this->interrupted($sink, stopAt: 5);
        $this->completed($sink);

        self::assertSame("n\n0\n1\n2\n2\n3\n4\n4\n5\n", $this->read('out.csv'));
    }

    #[Test]
    public function aRunFromTheBeginningStillOverwrites(): void
    {
        $sink = new CsvSink($this->path('out.csv'));

        $this->interrupted($sink, stopAt: 1); // before the first checkpoint
        $this->completed($sink);
        $this->completed($sink);                   // the run before it cleared the checkpoint

        self::assertSame("n\n0\n1\n2\n3\n4\n5\n", $this->read('out.csv'));
    }

    #[Test]
    public function aRunThatIgnoresAnExistingFileLeavesItAloneWhenItIsRepeated(): void
    {
        file_put_contents($this->path('out.csv'), "kept\n");
        $sink = new CsvSink($this->path('out.csv'), SaveMode::IgnoreIfExists);

        $this->interrupted($sink);
        self::assertFalse($this->checkpoint()->hasCheckpoint(), 'nothing was written, so there is nothing to resume');
        $this->completed($sink);

        self::assertSame("kept\n", $this->read('out.csv'));
    }

    #[Test]
    public function aBranchThatIgnoresItsFileKeepsTheRunFromSavingACheckpoint(): void
    {
        file_put_contents($this->path('even.csv'), "kept\n");
        $sink = BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] % 2 === 0, new CsvSink($this->path('even.csv'), SaveMode::IgnoreIfExists)],
            [static fn(DataRecord $r): bool => true, new JsonSink($this->path('odd.jsonl'))],
        ]);

        $this->interrupted($sink);
        $this->completed($sink);

        self::assertSame("kept\n", $this->read('even.csv'));
        self::assertSame("{\"n\":1}\n{\"n\":3}\n{\"n\":5}\n", $this->read('odd.jsonl'));
    }

    /** @return iterable<string, array{\Closure(string): Sink}> */
    public static function sinksThatCannotResume(): iterable
    {
        yield 'XmlSink' => [static fn(string $path): Sink => new XmlSink($path)];
        yield 'XmlSink that ignores an existing file' => [static fn(string $path): Sink => new XmlSink($path, saveMode: SaveMode::IgnoreIfExists)];
        yield 'BranchSink with an XmlSink' => [static fn(string $path): Sink => BranchSink::validInvalid(new ArraySink(), new XmlSink($path))];
    }

    /** @param \Closure(string): Sink $sink */
    #[DataProvider('sinksThatCannotResume')]
    #[Test]
    public function aCheckpointWithAnXmlSinkIsRefusedBeforeTheRun(\Closure $sink): void
    {
        file_put_contents($this->path('out.xml'), '<root/>');
        $pipeline = DataFlow::pipeline()->named('invoices')->from(new ArraySource([]))->into($sink($this->path('out.xml')));
        $pipeline->build(); // allowed without a checkpoint

        try {
            $pipeline->withCheckpoint($this->checkpoint())->build();
            self::fail('an XML document cannot be appended to, so a resumed run would lose it');
        } catch (PipelineConfigurationException $e) {
            self::assertSame('invoices', $e->subject);
        }

        self::assertSame('<root/>', $this->read('out.xml'));
    }

    private function interrupted(Sink $sink, int $stopAt = 3): void
    {
        try {
            DataFlow::pipeline()
                ->from(new ArraySource(self::rows()))
                ->pipe(new MapStage(static fn(array $row): array => $row['n'] === $stopAt ? throw new \RuntimeException('stop') : $row))
                ->onError(ErrorPolicy::Fail)
                ->withBatchSize(2)
                ->withCheckpoint($this->checkpoint())
                ->into($sink)
                ->run();
            self::fail('the run must stop in the middle');
        } catch (StageFailedException) {
        }
    }

    private function completed(Sink $sink): PipelineResult
    {
        return DataFlow::pipeline()->from(new ArraySource(self::rows()))
            ->withBatchSize(2)->withCheckpoint($this->checkpoint())->into($sink)->run();
    }

    /** A new instance reads the file, as the next process does. */
    private function checkpoint(): Checkpoint
    {
        return new Checkpoint('job', $this->dir);
    }

    /** @return list<array{n: int}> */
    private static function rows(): array
    {
        return array_map(static fn(int $n): array => ['n' => $n], range(0, 5));
    }

    private function path(string $file): string
    {
        return $this->dir . '/' . $file;
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->path($file));
    }
}
