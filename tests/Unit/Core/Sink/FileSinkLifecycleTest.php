<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Sink;

use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Configuration\XmlLayout;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\DataFlow\Exception\UnwritableRecordException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CsvSink::class)]
#[CoversClass(JsonSink::class)]
#[CoversClass(XmlSink::class)]
final class FileSinkLifecycleTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'df-file-sink-');
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public static function sinkTypes(): iterable
    {
        yield 'csv' => [CsvSink::class];
        yield 'json' => [JsonSink::class];
        yield 'xml' => [XmlSink::class];
    }

    #[DataProvider('sinkTypes')]
    #[Test]
    public function ignoredFileClosesAndRejectsSubsequentWrites(string $type): void
    {
        file_put_contents($this->path, 'existing');
        $sink = new $type($this->path, saveMode: SaveMode::IgnoreIfExists);
        $record = new ImmutableRecord(0, ['id' => 1]);
        self::assertFalse($sink->isOpen());
        $sink->open();
        self::assertTrue($sink->isOpen());
        $sink->write($record);
        $sink->flush();
        $sink->close();
        $sink->close();
        self::assertFalse($sink->isOpen());
        self::assertSame(0, $sink->writtenCount());
        self::assertSame('existing', file_get_contents($this->path));

        $this->expectException(SinkNotOpenException::class);
        $sink->write($record);
    }

    #[DataProvider('sinkTypes')]
    #[Test]
    public function errorIfExistsPreservesOriginalFile(string $type): void
    {
        file_put_contents($this->path, 'existing');
        $sink = new $type($this->path, saveMode: SaveMode::ErrorIfExists);
        try {
            $sink->open();
            self::fail('The existing destination must not be overwritten.');
        } catch (SinkIoFailedException) {
            self::assertFalse($sink->isOpen());
            self::assertSame('existing', file_get_contents($this->path));
        }
    }

    #[Test]
    public function csvWithoutHeaderAndWithFormulaEscapingPreservesData(): void
    {
        $sink = new CsvSink($this->path, dialect: new CsvDialect(header: false), escapeFormulas: true);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['empty' => '', 'number' => '-12', 'formula' => '=1+1', 'name' => 'plain']));
        $sink->close();
        self::assertSame(",-12,'=1+1,plain\n", file_get_contents($this->path));
    }

    #[Test]
    public function csvAppendRecognizesUtf8BomAndHeaderOrder(): void
    {
        file_put_contents($this->path, "\xEF\xBB\xBFb,a\n1,2\n");
        $sink = new CsvSink($this->path, saveMode: SaveMode::Append);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['a' => 3, 'b' => 4]));
        $sink->close();
        self::assertSame("\xEF\xBB\xBFb,a\n1,2\n4,3\n", file_get_contents($this->path));
    }

    #[Test]
    public function csvRejectsUnrepresentableFieldWithoutWritingPartialRow(): void
    {
        $sink = new CsvSink($this->path);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['id' => 1]));
        try {
            $sink->write(new ImmutableRecord(1, ['id' => new \stdClass()]));
            self::fail('An unsupported field must be rejected.');
        } catch (UnwritableRecordException $error) {
            self::assertNotNull($error->getPrevious());
        } finally {
            $sink->close();
        }
        self::assertSame("id\n1\n", file_get_contents($this->path));
    }

    #[Test]
    public function csvRejectsScalarPayload(): void
    {
        $sink = new CsvSink($this->path);
        $sink->open();
        try {
            $this->expectException(UnwritableRecordException::class);
            $sink->write(new ImmutableRecord(0, 'scalar'));
        } finally {
            $sink->close();
        }
    }

    #[Test]
    public function csvAppendsWithoutHeader(): void
    {
        file_put_contents($this->path, "1,2\n");
        $sink = new CsvSink($this->path, saveMode: SaveMode::Append, dialect: new CsvDialect(header: false));
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['a' => 3, 'b' => 4]));
        $sink->close();
        self::assertSame("1,2\n3,4\n", file_get_contents($this->path));
    }

    #[Test]
    public function xmlAppendIsRejectedBeforeModifyingTheDestination(): void
    {
        file_put_contents($this->path, '<records/>');
        $sink = new XmlSink($this->path, saveMode: SaveMode::Append);
        try {
            $sink->open();
            self::fail('Appending to a complete XML document is unsupported.');
        } catch (SinkConfigurationException) {
            self::assertSame('<records/>', file_get_contents($this->path));
            self::assertFalse($sink->isOpen());
        }
    }

    #[Test]
    public function invalidXmlRootDoesNotOpenTheSink(): void
    {
        $sink = new XmlSink($this->path, new XmlLayout(rootElement: 'invalid root'));
        try {
            $sink->open();
            self::fail('An invalid XML root must be rejected.');
        } catch (SinkConfigurationException $error) {
            self::assertNotNull($error->getPrevious());
            self::assertFalse($sink->isOpen());
        }
    }

    #[Test]
    public function xmlHandlesScalarAndNumericKeysAndRejectsArrayAttributes(): void
    {
        $sink = new XmlSink($this->path);
        $sink->open();
        $sink->write(new ImmutableRecord(0, 'scalar'));
        $sink->write(new ImmutableRecord(1, [0 => 'numeric', 'empty' => []]));
        try {
            $sink->write(new ImmutableRecord(2, ['@invalid' => ['x']]));
            self::fail('An array attribute must be rejected.');
        } catch (UnwritableRecordException $error) {
            self::assertNotNull($error->getPrevious());
        } finally {
            $sink->close();
        }
        $document = new \DOMDocument();
        self::assertTrue($document->load($this->path));
        self::assertSame('scalar', $document->getElementsByTagName('value')->item(0)->textContent);
        self::assertSame('numeric', $document->getElementsByTagName('item')->item(0)->textContent);
        self::assertSame(2, $sink->writtenCount());
    }
}
