<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\Core\Source\JsonSource;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SinkWriteFailedException;
use KaririCode\DataFlow\Exception\UnsupportedValueException;
use KaririCode\DataFlow\Exception\UnwritableRecordException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Hostile input against the controls that SECURITY.md names: each one ends in a refusal. */
#[CoversClass(Checkpoint::class)]
#[CoversClass(CsvSink::class)]
#[CoversClass(CsvSource::class)]
#[CoversClass(HttpSource::class)]
#[CoversClass(JsonSource::class)]
#[CoversClass(XmlSink::class)]
#[Group('fail-closed')]
#[Group('security')]
final class HostileInputTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/df-hostile-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /** @return iterable<string, array{string}> */
    public static function urlsOutsideTheAllowList(): iterable
    {
        yield 'link-local address' => ['http://169.254.169.254/latest/meta-data'];
        yield 'allowed name as a user name' => ['https://api.example.com@evil.example/'];
        yield 'allowed name before a backslash' => ['https://api.example.com\\@evil.example/'];
        yield 'allowed name as a prefix' => ['https://api.example.com.evil.example/'];
        yield 'allowed name as a suffix' => ['https://evil-api.example.com/'];
        yield 'allowed name in the fragment' => ['https://evil.example#@api.example.com/'];
        yield 'no host' => ['http:api.example.com'];
    }

    #[DataProvider('urlsOutsideTheAllowList')]
    #[Test]
    public function aUrlOutsideTheAllowListIsRefusedBeforeAnyRequest(string $url): void
    {
        $this->expectException(SourceConfigurationException::class);
        new HttpSource($url, static fn(array $body): array => $body, options: new HttpOptions(allowedHosts: ['api.example.com']));
    }

    /** @return iterable<string, array{string}> */
    public static function formulaPrefixes(): iterable
    {
        yield 'equals' => ['='];
        yield 'plus' => ['+'];
        yield 'minus' => ['-'];
        yield 'at' => ['@'];
        yield 'tab' => ["\t="];
        yield 'carriage return' => ["\r="];
        yield 'null byte' => ["\0="];
    }

    #[DataProvider('formulaPrefixes')]
    #[Test]
    public function aCellNeverReachesTheSpreadsheetAsAFormula(string $prefix): void
    {
        $sink = new CsvSink($this->path('out.csv'), escapeFormulas: true);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['name' => $prefix . 'HYPERLINK("http://evil.example")']));
        $sink->close();

        [, $row] = iterator_to_array(self::rows($this->path('out.csv')), false);
        self::assertSame("'" . $prefix . 'HYPERLINK("http://evil.example")', $row[0]);
    }

    /** @return iterable<string, array{string, \Closure(string): Source}> */
    public static function linesThatDoNotParse(): iterable
    {
        yield 'CSV row wider than its header' => ["id\n1\n2,<injected>\n", static fn(string $path): Source => new CsvSource($path)];
        yield 'broken JSON line' => ["{\"id\":\"1\"}\n{\"id\":<injected>}\n", static fn(string $path): Source => new JsonSource($path)];
    }

    /** @param \Closure(string): Source $source */
    #[DataProvider('linesThatDoNotParse')]
    #[Test]
    public function aLineThatDoesNotParseNeverReachesTheSink(string $content, \Closure $source): void
    {
        file_put_contents($this->path('in'), $content);
        $sink   = new ArraySink();
        $result = DataFlow::pipeline()->from($source($this->path('in')))->into($sink)->run();

        self::assertSame([['id' => '1']], $sink->payloads());
        self::assertSame(1, $result->deadLetterCount);
    }

    #[Test]
    public function markupInAnAttributeNameRefusesTheRecord(): void
    {
        $sink = new XmlSink($this->path('out.xml'));
        $sink->open();

        try {
            $sink->write(new ImmutableRecord(0, ['@id="1"><injected/><x y' => 'v']));
            self::fail('a field name must not add markup');
        } catch (SinkWriteFailedException) {
        } finally {
            $sink->close();
        }

        self::assertStringNotContainsString('injected', (string) file_get_contents($this->path('out.xml')));
    }

    #[Test]
    public function markupInAnElementNameBecomesTheValueOfAnAttribute(): void
    {
        $sink = new XmlSink($this->path('out.xml'));
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['x><injected/><x' => 'v']));
        $sink->close();

        $document = new \DOMDocument();
        self::assertTrue($document->load($this->path('out.xml')));
        self::assertCount(0, $document->getElementsByTagName('injected'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function valuesThatXmlCannotHold(): iterable
    {
        foreach (['vertical tab' => "\x0B", 'NUL' => "\0", 'U+FFFE' => "\u{FFFE}", 'not UTF-8' => "\xFF", 'surrogate' => "\xED\xA0\x80"] as $name => $bytes) {
            $text = "line{$bytes}break";

            yield "{$name} in an element" => [['note' => $text]];
            yield "{$name} in the text beside attributes" => [['note' => ['@id' => '1', '#text' => $text]]];
            yield "{$name} in an attribute" => [['@note' => $text]];
            yield "{$name} in a field name" => [[$text => 'v']];
            yield "{$name} in the name of an attribute" => [['@' . $text => 'v']];
            yield "{$name} in a list" => [['note' => ['whole', $text]]];
        }
    }

    /** @param array<string, mixed> $payload */
    #[DataProvider('valuesThatXmlCannotHold')]
    #[Test]
    public function aValueThatXmlCannotHoldRefusesTheRecordAndKeepsTheDocumentReadable(array $payload): void
    {
        $sink = new XmlSink($this->path('out.xml'));
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['note' => 'first']));

        try {
            $sink->write(new ImmutableRecord(1, $payload));
            self::fail('one value must not make the document unreadable');
        } catch (UnwritableRecordException $e) {
            self::assertSame(1, $e->recordIndex);
            self::assertInstanceOf(UnsupportedValueException::class, $e->getPrevious());
        } finally {
            $sink->close();
        }

        $document = new \DOMDocument();
        self::assertTrue($document->load($this->path('out.xml')));
        self::assertSame('first', $document->textContent);
    }

    #[Test]
    public function aCheckpointNameCannotLeaveItsDirectory(): void
    {
        $checkpoint = new Checkpoint('../../outside/job', $this->dir);
        $checkpoint->save(1);

        self::assertSame($this->dir, dirname($checkpoint->path()));
        self::assertFileExists($checkpoint->path());
    }

    /** @return \Generator<int, list<string|null>> */
    private static function rows(string $path): \Generator
    {
        $file = fopen($path, 'r');

        while (is_array($row = fgetcsv($file, escape: ''))) {
            yield $row;
        }

        fclose($file);
    }

    private function path(string $file): string
    {
        return $this->dir . '/' . $file;
    }
}
