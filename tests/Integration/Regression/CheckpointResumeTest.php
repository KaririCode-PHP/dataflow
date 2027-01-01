<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\OutputFile;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Exception\UnwritableRecordException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A run that resumes from a checkpoint keeps the rows the first run wrote.
 *
 * Every first run reads six rows, two per batch, and stops at the fourth:
 * the checkpoint is at row 1, and row 2 is written after it.
 */
#[CoversClass(BatchPipeline::class)]
#[CoversClass(Checkpoint::class)]
#[CoversClass(ArraySink::class)]
#[CoversClass(BranchSink::class)]
#[CoversClass(CsvSink::class)]
#[CoversClass(JsonSink::class)]
#[CoversClass(OutputFile::class)]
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

    /** @return iterable<string, array{string, \Closure(string): Sink}> */
    public static function sinksThatIgnoreAFile(): iterable
    {
        yield 'CSV' => ['even.csv', static fn(string $path): Sink => new CsvSink($path, SaveMode::IgnoreIfExists)];
        yield 'JSON Lines' => ['even.jsonl', static fn(string $path): Sink => new JsonSink($path, saveMode: SaveMode::IgnoreIfExists)];
        yield 'XML' => ['even.xml', static fn(string $path): Sink => new XmlSink($path, saveMode: SaveMode::IgnoreIfExists)];
    }

    /**
     * The run started again from the beginning, and the sink that appends got its rows again.
     *
     * @param \Closure(string): Sink $ignoring
     */
    #[DataProvider('sinksThatIgnoreAFile')]
    #[Test]
    public function aBranchThatIgnoresItsFileResumesTheOtherOne(string $name, \Closure $ignoring): void
    {
        file_put_contents($this->path($name), "kept\n");
        $sink = fn(): BranchSink => BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] % 2 === 0, $ignoring($this->path($name))],
            [static fn(DataRecord $r): bool => true, new JsonSink($this->path('odd.jsonl'), saveMode: SaveMode::Append)],
        ]);

        $this->interrupted($sink(), stopAt: 4);
        $this->completed($sink());

        self::assertSame("kept\n", $this->read($name));
        self::assertSame("{\"n\":1}\n{\"n\":3}\n{\"n\":5}\n", $this->read('odd.jsonl'));
    }

    /**
     * Without the file the sink would write, and only the records after the checkpoint.
     *
     * @param \Closure(string): Sink $ignoring
     */
    #[DataProvider('sinksThatIgnoreAFile')]
    #[Test]
    public function aBranchWhoseIgnoredFileIsGoneStartsAgain(string $name, \Closure $ignoring): void
    {
        file_put_contents($this->path($name), "kept\n");
        $sink     = BranchSink::pairs([[static fn(DataRecord $r): bool => $r->payload()['n'] % 2 === 0, $ignoring($this->path($name))], [static fn(DataRecord $r): bool => true, new JsonSink($this->path('odd.jsonl'))]]);
        $this->interrupted($sink);
        unlink($this->path($name));

        $this->completed($sink);

        self::assertSame("{\"n\":1}\n{\"n\":3}\n{\"n\":5}\n", $this->read('odd.jsonl'));
        foreach ([0, 2, 4] as $n) {
            self::assertStringContainsString((string) $n, $this->read($name));
        }
    }

    #[Test]
    public function aBranchWhereEverySinkIgnoresItsFileSavesNoCheckpoint(): void
    {
        file_put_contents($this->path('out.csv'), "kept\n");

        $this->interrupted(BranchSink::pairs([[static fn(DataRecord $r): bool => true, new CsvSink($this->path('out.csv'), SaveMode::IgnoreIfExists)]]));

        self::assertFalse($this->checkpoint()->hasCheckpoint());
    }

    // ── A sink that cannot continue its output ───────────────────────────

    /** @return iterable<string, array{SaveMode}> */
    public static function modesOfAnXmlDocument(): iterable
    {
        yield 'Overwrite' => [SaveMode::Overwrite];
        yield 'IgnoreIfExists' => [SaveMode::IgnoreIfExists];
        yield 'ErrorIfExists' => [SaveMode::ErrorIfExists];
    }

    #[DataProvider('modesOfAnXmlDocument')]
    #[Test]
    public function aRunAfterAnInterruptedOneWritesTheWholeXmlDocument(SaveMode $mode): void
    {
        $sink = fn(): XmlSink => new XmlSink($this->path('out.xml'), saveMode: $mode);

        $this->interrupted($sink());
        $result = $this->completed($sink());

        self::assertFalse($result->wasResumed(), 'one cannot append to a document');
        self::assertSame(6, $result->processedCount);
        self::assertSame(range(0, 5), $this->numbersInTheDocument());
    }

    #[Test]
    public function aCheckpointOfAnEarlierReleaseDoesNotCutTheXmlDocumentShort(): void
    {
        $this->checkpoint()->save(3);

        self::assertSame(-1, $this->completed(new XmlSink($this->path('out.xml')))->resumedFromIndex);
        self::assertSame(range(0, 5), $this->numbersInTheDocument());
    }

    #[Test]
    public function anXmlSinkInABranchMakesEverySinkStartAgain(): void
    {
        $sink = fn(): BranchSink => BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] % 2 === 0, new JsonSink($this->path('even.jsonl'), saveMode: SaveMode::ErrorIfExists)],
            [static fn(DataRecord $r): bool => true, new XmlSink($this->path('out.xml'))],
        ]);

        $this->interrupted($sink());
        $result = $this->completed($sink());

        self::assertSame(-1, $result->resumedFromIndex);
        self::assertSame("{\"n\":0}\n{\"n\":2}\n{\"n\":4}\n", $this->read('even.jsonl'));
        self::assertSame([1, 3, 5], $this->numbersInTheDocument());
    }

    #[Test]
    public function anXmlDocumentOfAnotherRunIsStillIgnored(): void
    {
        file_put_contents($this->path('out.xml'), '<root/>');
        $sink = new XmlSink($this->path('out.xml'), saveMode: SaveMode::IgnoreIfExists);

        $this->interrupted($sink);
        $this->completed($sink);

        self::assertSame('<root/>', $this->read('out.xml'));
    }

    // ── A run that stops before its first checkpoint ─────────────────────

    /** @return iterable<string, array{\Closure(string, SaveMode): Sink, SaveMode, string}> */
    public static function sinksThatProtectAFile(): iterable
    {
        foreach ([SaveMode::Overwrite, SaveMode::IgnoreIfExists, SaveMode::ErrorIfExists] as $mode) {
            yield "CSV, {$mode->name}" => [static fn(string $path, SaveMode $mode): Sink => new CsvSink($path, $mode), $mode, "n\n0\n1\n2\n3\n4\n5\n"];
            yield "JSON Lines, {$mode->name}" => [static fn(string $path, SaveMode $mode): Sink => new JsonSink($path, saveMode: $mode), $mode, "{\"n\":0}\n{\"n\":1}\n{\"n\":2}\n{\"n\":3}\n{\"n\":4}\n{\"n\":5}\n"];
        }
    }

    /** @param \Closure(string, SaveMode): Sink $sink */
    #[DataProvider('sinksThatProtectAFile')]
    #[Test]
    public function aFileLeftBeforeTheFirstCheckpointIsWrittenAgain(\Closure $sink, SaveMode $mode, string $whole): void
    {
        $this->interrupted($sink($this->path('out'), $mode), stopAt: 1);
        self::assertNotSame('', $this->read('out'), 'the first run leaves a partial file');

        $result = $this->completed($sink($this->path('out'), $mode));

        self::assertSame(-1, $result->resumedFromIndex);
        self::assertSame($whole, $this->read('out'));
    }

    #[Test]
    public function anAppendingRunKeepsWhatWasThereWhenItStartsAgain(): void
    {
        file_put_contents($this->path('out.csv'), "n\n9\n");
        $sink = new CsvSink($this->path('out.csv'), SaveMode::Append);

        $this->interrupted($sink, stopAt: 1);
        $this->completed($sink);

        self::assertSame("n\n9\n0\n0\n1\n2\n3\n4\n5\n", $this->read('out.csv'));
    }

    #[Test]
    public function aRunShorterThanABatchNeedsNoCheckpointDirectory(): void
    {
        $result = DataFlow::pipeline()->from(new ArraySource([['n' => 0]]))
            ->withCheckpoint(new Checkpoint('job', $this->dir . '/missing'))->into(new CsvSink($this->path('out.csv')))->run();

        self::assertSame(1, $result->writtenCount);
    }

    // ── The file of the checkpoint ───────────────────────────────────────

    /** @return iterable<string, array{SaveMode, string}> */
    public static function modesOnAnotherFile(): iterable
    {
        yield 'Overwrite' => [SaveMode::Overwrite, "n\n0\n1\n2\n3\n4\n5\n"];
        yield 'Append' => [SaveMode::Append, "n\n9\n0\n1\n2\n3\n4\n5\n"];
        yield 'IgnoreIfExists' => [SaveMode::IgnoreIfExists, "n\n9\n"];
    }

    #[DataProvider('modesOnAnotherFile')]
    #[Test]
    public function anotherFileGetsEveryRowUnderItsSaveMode(SaveMode $mode, string $content): void
    {
        $this->interrupted(new CsvSink($this->path('first.csv'), $mode));
        file_put_contents($this->path('other.csv'), "n\n9\n");

        $result = $this->completed(new CsvSink($this->path('other.csv'), $mode));

        self::assertSame(-1, $result->resumedFromIndex);
        self::assertSame($content, $this->read('other.csv'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function anotherFileIsRefusedWhenItsSaveModeProtectsIt(): void
    {
        $this->interrupted(new CsvSink($this->path('first.csv'), SaveMode::ErrorIfExists));
        file_put_contents($this->path('other.csv'), "a,b\n1,2\n");

        try {
            $this->completed(new CsvSink($this->path('other.csv'), SaveMode::ErrorIfExists));
            self::fail('the checkpoint belongs to first.csv');
        } catch (SinkIoFailedException) {
            self::assertSame("a,b\n1,2\n", $this->read('other.csv'));
        }
    }

    /** @return iterable<string, array{Sink, string}> */
    private function protectedSinks(): iterable
    {
        foreach ([SaveMode::ErrorIfExists, SaveMode::IgnoreIfExists] as $mode) {
            yield 'csv ' . $mode->name => [new CsvSink($this->path("{$mode->name}.csv"), $mode), "{$mode->name}.csv"];
            yield 'json ' . $mode->name => [new JsonSink($this->path("{$mode->name}.jsonl"), saveMode: $mode), "{$mode->name}.jsonl"];
            yield 'xml ' . $mode->name => [new XmlSink($this->path("{$mode->name}.xml"), saveMode: $mode), "{$mode->name}.xml"];
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aShorterFileInThePlaceOfTheOutputIsKeptWhenItsSaveModeProtectsIt(): void
    {
        foreach ($this->protectedSinks() as $case => [$sink, $name]) {
            $this->interrupted($sink);
            file_put_contents($this->path($name), 'x');

            try {
                $this->completed($sink);
                self::assertStringEndsWith('IgnoreIfExists', $case, 'ErrorIfExists refuses a file that is not the output of the run');
            } catch (SinkIoFailedException) {
                self::assertStringEndsWith('ErrorIfExists', $case);
            }

            self::assertSame('x', $this->read($name), $case);
            $this->checkpoint()->reset();
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aCheckpointOfAnEarlierReleaseAppendsNothingToAFileThatIsToBeIgnored(): void
    {
        file_put_contents($this->path('out.csv'), "id\nforeign\n");
        file_put_contents($this->checkpoint()->path(), '{"index":1,"pipeline":"job","ts":1}');

        $this->completed(new CsvSink($this->path('out.csv'), SaveMode::IgnoreIfExists));

        self::assertSame("id\nforeign\n", $this->read('out.csv'));
    }

    #[TestWith([SaveMode::Overwrite])]
    #[TestWith([SaveMode::Append])]
    #[Test]
    public function aFileThatLostRowsOfTheCheckpointIsWrittenAgain(SaveMode $mode): void
    {
        $sink = new CsvSink($this->path('out.csv'), $mode);
        $this->interrupted($sink);
        file_put_contents($this->path('out.csv'), "n\n");

        self::assertSame(-1, $this->completed($sink)->resumedFromIndex);
        self::assertSame("n\n0\n1\n2\n3\n4\n5\n", $this->read('out.csv'));
    }

    #[Test]
    public function aCheckpointOfAnEarlierReleaseStillResumes(): void
    {
        file_put_contents($this->path('out.csv'), "n\n0\n1\n");
        file_put_contents($this->checkpoint()->path(), '{"index":1,"pipeline":"job","ts":1}');

        self::assertSame(1, $this->completed(new CsvSink($this->path('out.csv')))->resumedFromIndex);
        self::assertSame("n\n0\n1\n2\n3\n4\n5\n", $this->read('out.csv'));
    }

    #[Test]
    public function aBranchWithAnotherNumberOfSinksStartsAgain(): void
    {
        $all = static fn(DataRecord $r): bool => true;
        $this->interrupted(BranchSink::pairs([[$all, new CsvSink($this->path('out.csv'))]]));

        $result = $this->completed(BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] === 0, new ArraySink()],
            [$all, new CsvSink($this->path('out.csv'))],
        ]));

        self::assertSame(-1, $result->resumedFromIndex);
        self::assertSame("n\n1\n2\n3\n4\n5\n", $this->read('out.csv'));
    }

    #[Test]
    public function aBranchStartsAgainAsAWholeWhenOneFileIsGone(): void
    {
        $sink = fn(): BranchSink => BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] % 2 === 0, new CsvSink($this->path('even.csv'), SaveMode::IgnoreIfExists)],
            [static fn(DataRecord $r): bool => true, new CsvSink($this->path('odd.csv'))],
        ]);
        $this->interrupted($sink());
        unlink($this->path('odd.csv'));

        $this->completed($sink());

        self::assertSame("n\n0\n2\n4\n", $this->read('even.csv'));
        self::assertSame("n\n1\n3\n5\n", $this->read('odd.csv'));
    }

    #[Test]
    public function aSinkOfTheApplicationIsOpenedAndGetsTheRemainingRecords(): void
    {
        $sink = new class implements Sink {
            /** @var list<mixed> */
            public array $kept = [];

            public function open(): void {}

            public function write(DataRecord $record): void
            {
                $this->kept[] = $record->payload()['n'];
            }

            public function flush(): void {}

            public function writtenCount(): int
            {
                return count($this->kept);
            }

            public function close(): void {}

            public function name(): string
            {
                return 'own';
            }
        };

        $this->interrupted($sink);
        $this->completed($sink);

        self::assertSame([0, 1, 2, 2, 3, 4, 5], $sink->kept);
    }

    #[Test]
    public function anArraySinkKeepsTheRecordsOfTheInterruptedRun(): void
    {
        $sink = new ArraySink();

        $this->interrupted($sink);
        $this->completed($sink);
        self::assertSame([0, 1, 2, 2, 3, 4, 5], array_column($sink->payloads(), 'n'));

        $this->completed($sink); // a run from the beginning
        self::assertSame([0, 1, 2, 3, 4, 5], array_column($sink->payloads(), 'n'));
    }

    // ── A line cut by a process that was killed ──────────────────────────

    /** @return iterable<string, array{CsvDialect, string, string}> what follows the checkpoint, and what of it stays */
    public static function cutCsvLines(): iterable
    {
        $quoted    = new CsvDialect();
        $backslash = new CsvDialect(escape: '\\');

        foreach (['' => $quoted, ', with an escape character' => $backslash] as $with => $dialect) {
            yield "in a cell{$with}" => [$dialect, '2,"te', ''];
            yield "in the first cell{$with}" => [$dialect, '2', ''];
            yield "at a line break in a cell{$with}" => [$dialect, "2,\"te\n", ''];
            yield "after a quote in a cell{$with}" => [$dialect, "2,\"te\"\"\n", ''];
            yield "after a whole row{$with}" => [$dialect, "2,\"te\n\"\n3,\"te\n", "2,\"te\n\"\n"];
            yield "nowhere{$with}" => [$dialect, "2,te\n3,\"t,\"\"e\"\n", "2,te\n3,\"t,\"\"e\"\n"];
        }

        yield 'after an escaped quote, or behind a cell that ends in a backslash' => [$backslash, "2,\"te\\\"\n", ''];
        yield 'after a cell that ends in a backslash' => [$backslash, "1,\"C:\\\"\n2,\"te\n", "1,\"C:\\\"\n"];
        yield 'after two such cells' => [$backslash, "1,\"C:\\\"\n2,\"D:\\\\\"\n3,\"te\n", "1,\"C:\\\"\n2,\"D:\\\\\"\n"];
        yield 'after such a cell and a row without quotes' => [$backslash, "1,\"C:\\\"\n2,x\n3", "1,\"C:\\\"\n2,x\n"];
        yield 'after such a cell that is not the last of its row' => [$backslash, "\"C:\\\",1\n2,\"te\n", "\"C:\\\",1\n"];
        yield 'after a cell with an escaped quote and a line break' => [$backslash, "1,\"a\\\"\nb\"\n2,\"te\n", "1,\"a\\\"\nb\"\n"];
        yield 'after the quote of a cell of a row that lacks another one' => [$backslash, "\"1\\\"\n", ''];
        yield 'after the row of another program' => [$backslash, "5\" pipe\n\"a\"b,1\r\n\"7\"\r\n2,\"te\n", "5\" pipe\n\"a\"b,1\r\n\"7\"\r\n"];
        yield 'in the row of another program' => [$backslash, "1,x\n5\" pi", "1,x\n"];
    }

    #[DataProvider('cutCsvLines')]
    #[Test]
    public function aCutCsvLineIsRemovedBeforeTheRunGoesOn(CsvDialect $dialect, string $after, string $stays): void
    {
        $sink = new CsvSink($this->path('out.csv'), dialect: $dialect);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['n' => 0, 'text' => "a\n\"b"]));
        $sink->flush();
        $position = $sink->position() ?? [];
        $sink->close();
        $before = $this->read('out.csv');
        file_put_contents($this->path('out.csv'), $after, \FILE_APPEND);

        self::assertTrue($sink->canResume($position));
        $sink->resume($position);
        $sink->write(new ImmutableRecord(1, ['n' => 4, 'text' => 'z']));
        $sink->close();

        self::assertSame($before . $stays . "4,z\n", $this->read('out.csv'));
    }

    /** The text that fputcsv() writes, cut at every byte: what stays is always the rows before the cut. */
    #[Test]
    public function aFileThatIsCutAnywhereKeepsItsWholeRows(): void
    {
        $dialect = new CsvDialect(escape: '\\', header: false);
        $rows    = [['C:\\', 'a b'], ["say \\\"hi\\\"\n", 'x'], ['"', '\\\\'], ["end\\\",\n", "two\nlines"], ['plain', 'row']];
        $memory  = fopen('php://memory', 'w+');
        self::assertIsResource($memory);
        $ends = [0];
        foreach ($rows as $row) {
            fputcsv($memory, $row, ',', '"', '\\');
            $ends[] = (int) ftell($memory);
        }
        $text = (string) stream_get_contents($memory, offset: 0);

        foreach (range(0, \strlen($text)) as $cut) {
            file_put_contents($this->path('cut.csv'), substr($text, 0, $cut));
            new OutputFile($this->path('cut.csv'), 'csv:cut.csv')->removeCutLine(position: ['length' => 0], csv: $dialect, columns: 2);

            self::assertContains(\strlen($this->read('cut.csv')), $ends, "cut after {$cut} bytes");
            self::assertLessThanOrEqual($cut, \strlen($this->read('cut.csv')));
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function filesWithoutAFinalLineFeed(): iterable
    {
        yield 'CSV' => ['out.csv', "n\n7"];
        yield 'JSON Lines' => ['out.jsonl', '{"n":7}'];
    }

    /** Another program wrote the file: its last line stays as it is. */
    #[DataProvider('filesWithoutAFinalLineFeed')]
    #[Test]
    public function theFirstRowAppendedStartsOnALineOfItsOwn(string $name, string $content): void
    {
        file_put_contents($this->path($name), $content);
        $sink = str_ends_with($name, '.csv') ? new CsvSink($this->path($name), SaveMode::Append) : new JsonSink($this->path($name), saveMode: SaveMode::Append);

        $sink->open();
        $sink->close();
        self::assertSame($content, $this->read($name), 'without a row nothing changes');

        $sink->open();
        foreach ([8, 9] as $n) {
            $sink->write(new ImmutableRecord($n, ['n' => $n]));
            $sink->flush();
        }
        $sink->close();

        self::assertSame($content . ($name === 'out.csv' ? "\n8\n9\n" : "\n{\"n\":8}\n{\"n\":9}\n"), $this->read($name));
    }

    #[Test]
    public function aCutJsonLineIsRemovedBeforeTheRunGoesOn(): void
    {
        $sink = new JsonSink($this->path('out.jsonl'));
        $this->interrupted($sink);
        file_put_contents($this->path('out.jsonl'), '{"n":"cu', \FILE_APPEND);

        $this->completed($sink);

        self::assertStringNotContainsString('cu', $this->read('out.jsonl'));
        self::assertSame(self::ROWS_WITH_THE_THIRD_REPEATED, preg_replace('/\{"n":(\d)\}/', '$1', $this->read('out.jsonl')));
    }

    #[Test]
    public function aCutLineIsRemovedFromTheFileOfABranch(): void
    {
        $sink = fn(): BranchSink => BranchSink::pairs([
            [static fn(DataRecord $r): bool => $r->payload()['n'] === 0, new ArraySink()],
            [static fn(DataRecord $r): bool => true, new JsonSink($this->path('out.jsonl'))],
        ]);
        $this->interrupted($sink());
        file_put_contents($this->path('out.jsonl'), '{"n":"cu', \FILE_APPEND);

        $this->completed($sink());

        self::assertSame("{\"n\":1}\n{\"n\":2}\n{\"n\":2}\n{\"n\":3}\n{\"n\":4}\n{\"n\":5}\n", $this->read('out.jsonl'));
    }

    // ── A CSV file without a header row ──────────────────────────────────

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function recordsWithOtherKeys(): iterable
    {
        yield 'another order' => [['name' => 'c', 1 => 'x', "caf\xE9" => 'l', 'id' => 2], "2,c,x,l\n"];
        yield 'a missing field' => [['id' => 2, "caf\xE9" => 'l'], "2,,,l\n"];
    }

    /** @param array<array-key, mixed> $next */
    #[DataProvider('recordsWithOtherKeys')]
    #[Test]
    public function aResumedRunKeepsTheColumnsOfAFileWithoutAHeader(array $next, string $row): void
    {
        $first = ['id' => 1, 'name' => 'b', 1 => 'x', "caf\xE9" => 'l'];
        $run   = fn(ArraySource $source): PipelineResult => DataFlow::pipeline()->from($source)->withBatchSize(1)
            ->withCheckpoint($this->checkpoint())->into(new CsvSink($this->path('out.csv'), dialect: new CsvDialect(header: false)))->run();

        try {
            $run(new ArraySource([$first, 'not an array']));
            self::fail('the run must stop in the middle');
        } catch (UnwritableRecordException) {
        }

        $run(new ArraySource([$first, $next]));

        self::assertSame("1,b,x,l\n" . $row, $this->read('out.csv'));
    }

    /** @return list<int> */
    private function numbersInTheDocument(): array
    {
        $document = new \DOMDocument();
        self::assertTrue($document->load($this->path('out.xml')));

        return array_map(static fn(\DOMElement $n): int => (int) $n->textContent, iterator_to_array($document->getElementsByTagName('n'), false));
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
