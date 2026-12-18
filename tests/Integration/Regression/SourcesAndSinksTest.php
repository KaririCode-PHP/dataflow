<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Exception\UnwritableRecordException;
use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Configuration\XmlLayout;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\ValueFormatter;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\CachedSource;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\Core\Source\JsonSource;
use KaririCode\DataFlow\Core\Source\MergeSource;
use KaririCode\DataFlow\Core\Source\XmlSource;
use KaririCode\DataFlow\Tests\Fixture\ArrayCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for source and sink defects (4.2.0).
 */
#[CoversClass(CsvSource::class)]
#[CoversClass(XmlSource::class)]
#[CoversClass(CachedSource::class)]
#[CoversClass(HttpSource::class)]
#[CoversClass(CsvSink::class)]
#[CoversClass(XmlSink::class)]
#[CoversClass(BranchSink::class)]
final class SourcesAndSinksTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/df-io-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->dir);
    }

    /** @return list<\KaririCode\DataFlow\Contract\DataRecord> */
    private function drain(\KaririCode\DataFlow\Contract\Source $source): array
    {
        $source->open();
        $records = iterator_to_array($source->cursor(), false);
        $source->close();

        return $records;
    }

    private function file(string $name, string $content): string
    {
        file_put_contents($this->dir . '/' . $name, $content);

        return $this->dir . '/' . $name;
    }

    // ── Sources ──────────────────────────────────────────────────────────

    #[Test]
    public function arraySourceAcceptsAssociativeArrays(): void
    {
        $records = $this->drain(new ArraySource(['a' => ['x' => 1], 'b' => ['x' => 2]]));

        self::assertSame([0, 1], array_map(static fn($r) => $r->index(), $records));
    }

    #[Test]
    public function csvSourceStripsBomAndSkipsBlankLines(): void
    {
        $records = $this->drain(new CsvSource($this->file('bom.csv', "\xEF\xBB\xBFid,name\n1,a\n\n2,b\n")));

        self::assertSame([['id' => '1', 'name' => 'a'], ['id' => '2', 'name' => 'b']], array_map(static fn($r) => $r->payload(), $records));
    }

    #[Test]
    public function csvSourceRejectsDuplicateHeaders(): void
    {
        $this->expectException(SourceException::class);
        $this->drain(new CsvSource($this->file('dup.csv', "id,id\n1,2\n")));
    }

    #[Test]
    public function csvRoundTripIsRfc4180ForBackslashQuote(): void
    {
        $path = $this->dir . '/rt.csv';
        $sink = new CsvSink($path);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['v' => 'C:\\dir\\"quoted"']));
        $sink->close();

        self::assertSame('C:\\dir\\"quoted"', $this->drain(new CsvSource($path))[0]->payload()['v']);
    }

    #[Test]
    public function jsonSourceEmitsPoisonRecordForInvalidLine(): void
    {
        $records = $this->drain(new JsonSource($this->file('e.jsonl', "\xEF\xBB\xBF{\"a\":1}\n{broken\n{\"a\":2}\n")));

        self::assertSame(['a' => 1], $records[0]->payload());
        self::assertTrue($records[1]->isDeadLetter());
        self::assertSame('{broken', $records[1]->payload());
        self::assertStringContainsString('line 2', $records[1]->deadLetterReason() ?? '');
    }

    #[Test]
    public function jsonArrayModeRequiresListRoot(): void
    {
        $this->expectException(SourceException::class);
        $this->drain(new JsonSource($this->file('o.json', '{"a":1}'), arrayMode: true));
    }

    #[Test]
    public function xmlSourceReadsCdataAndMixedText(): void
    {
        $records = $this->drain(new XmlSource($this->file('c.xml', '<r><item id="7"><d><![CDATA[a <b>]]></d><t>x<i/>y</t></item></r>')));

        self::assertSame(['@id' => '7', 'd' => 'a <b>', 't' => ['i' => '', '#text' => 'xy']], $records[0]->payload());
    }

    #[Test]
    public function xmlSourceFailsLoudlyOnMalformedDocument(): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionCode(DfCode::SourceReadError->value);
        // The libxml wording differs across versions; the contract is a loud, named read error.
        $this->expectExceptionMessageMatches('/^\\[DF_5121\\] Source "xml:bad\\.xml" read error: .+/');
        $this->drain(new XmlSource($this->file('bad.xml', '<r><item><a>1</a></item><item><a>2</a>')));
    }

    #[Test]
    public function xmlSourceKeepsNestedSameNameElementsInsideParent(): void
    {
        $records = $this->drain(new XmlSource($this->file('n.xml', '<r><item><item>inner</item></item><item>2</item></r>')));

        self::assertCount(2, $records);
    }

    #[Test]
    public function mergeSourceReindexesAndTagsLineage(): void
    {
        $records = $this->drain(MergeSource::of(new ArraySource([[1], [2]], 'a'), new ArraySource([[3]], 'b')));

        self::assertSame([0, 1, 2], array_map(static fn($r) => $r->index(), $records));
        self::assertSame(['source:b'], $records[2]->tags());
    }

    #[Test]
    public function cachedSourceIsolatesSameBasenameInDifferentDirectories(): void
    {
        mkdir($this->dir . '/tenant-a');
        mkdir($this->dir . '/tenant-b');
        file_put_contents($this->dir . '/tenant-a/users.csv', "id\nA\n");
        file_put_contents($this->dir . '/tenant-b/users.csv', "id\nB\n");
        $cache = new ArrayCache();

        $a = $this->drain(new CachedSource(new CsvSource($this->dir . '/tenant-a/users.csv'), $cache));
        $b = $this->drain(new CachedSource(new CsvSource($this->dir . '/tenant-b/users.csv'), $cache));

        self::assertSame('A', $a[0]->payload()['id']);
        self::assertSame('B', $b[0]->payload()['id']);
        self::assertCount(2, $cache->store);
    }

    #[Test]
    public function cachedSourceReplaysDeadLetterStateAndRequiresKeyForClosures(): void
    {
        $cache = new ArrayCache();
        $path = $this->file('p.csv', "id\n1\n2,extra\n");

        $this->drain(new CachedSource(new CsvSource($path), $cache));
        $replayed = $this->drain(new CachedSource(new CsvSource($path), $cache));

        self::assertTrue($replayed[1]->isDeadLetter());

        $this->expectException(SourceException::class);
        new CachedSource(new GeneratorSource(static fn(): array => []), $cache);
    }

    #[Group('security')]
    #[Test]
    public function httpSourceRejectsNonHttpSchemes(): void
    {
        $this->expectException(SourceException::class);
        new HttpSource('file:///etc/passwd', static fn(array $b): array => $b);
    }

    #[Group('security')]
    #[Test]
    public function httpSourceOverRealCurlPaginatesGuardsAndRedacts(): void
    {
        $port   = random_int(20_000, 40_000);
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/http_fixture_router.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($server);

        try {
            for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; ++$i) {
                usleep(50_000);
            }

            $pages = $this->drain(new HttpSource(
                "http://127.0.0.1:{$port}/pages?page={page}",
                static fn(array $b): array => $b['data'],
                HttpPagination::byPage(static fn(array $b, int $page): ?int => $b['more'] ? $page + 1 : null),
            ));
            self::assertSame([1, 2, 3], array_map(static fn($r) => $r->payload()['p'], $pages));

            try {
                $this->drain(new HttpSource(
                    "http://127.0.0.1:{$port}/stuck",
                    static fn(array $b): array => $b['data'],
                    HttpPagination::byCursor(static fn(array $b): ?string => $b['next']),
                ));
                self::fail('a repeated cursor must abort');
            } catch (SourceException $e) {
                self::assertStringContainsString('cursor repeated', $e->getMessage());
            }

            try {
                $this->drain(new HttpSource("http://127.0.0.1:{$port}/secret?api_key=TOPSECRET", static fn(array $b): array => $b));
                self::fail('HTTP 500 must abort');
            } catch (SourceException $e) {
                self::assertStringContainsString('HTTP 500', $e->getMessage());
                self::assertStringNotContainsString('TOPSECRET', $e->getMessage());
            }

            // Without an allowlist, redirects are followed.
            $followed = $this->drain(new HttpSource("http://127.0.0.1:{$port}/redirect", static fn(array $b): array => $b['data']));
            self::assertSame([['p' => 1]], array_map(static fn($r) => $r->payload(), $followed));

            // With an allowlist, a redirect is refused even to the same host (fail closed).
            try {
                $this->drain(new HttpSource(
                    "http://127.0.0.1:{$port}/redirect",
                    static fn(array $b): array => $b['data'],
                    options: new HttpOptions(allowedHosts: ['127.0.0.1']),
                ));
                self::fail('an allowlisted source must not follow redirects');
            } catch (SourceException $e) {
                self::assertSame([ErrorKind::Protocol, DfCode::SourceProtocolError->value], [$e->kind, $e->getCode()]);
                self::assertStringContainsString('HTTP 302', $e->getMessage());
            }
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    // ── Sinks ────────────────────────────────────────────────────────────

    #[Test]
    public function csvSinkAlignsColumnsFillsMissingAndFormatsValues(): void
    {
        $path = $this->dir . '/out.csv';
        $sink = new CsvSink($path);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['a' => 1, 'b' => true, 'c' => new \DateTimeImmutable('2024-01-15 00:00:00+00:00')]));
        $sink->write(new ImmutableRecord(1, ['c' => null, 'a' => 2]));
        $sink->close();

        self::assertSame("a,b,c\n1,true,2024-01-15T00:00:00+00:00\n2,,\n", file_get_contents($path));
    }

    #[Test]
    public function csvSinkRejectsFieldsOutsideTheHeader(): void
    {
        $sink = new CsvSink($this->dir . '/x.csv');
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['a' => 1]));

        try {
            $sink->write(new ImmutableRecord(1, ['a' => 2, 'b' => 3]));
            self::fail('a field outside the header must be refused');
        } catch (UnwritableRecordException $e) {
            self::assertSame(['b'], $e->fields);
            self::assertStringContainsString('fields that are not in the CSV header', $e->getMessage());
        }
    }

    #[Test]
    public function csvSinkAppendReusesExistingHeaderOrder(): void
    {
        $path = $this->file('app.csv', "b,a\n1,2\n");
        $sink = new CsvSink($path, saveMode: SaveMode::Append);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['a' => 'A', 'b' => 'B']));
        $sink->close();

        self::assertSame("b,a\n1,2\nB,A\n", file_get_contents($path));
    }

    #[Test]
    public function jsonSinkSerializesDatesAsIso8601(): void
    {
        $path = $this->dir . '/o.jsonl';
        $sink = new JsonSink($path);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['at' => new \DateTimeImmutable('2024-01-15T10:00:00+00:00')]));
        $sink->close();

        self::assertSame("{\"at\":\"2024-01-15T10:00:00+00:00\"}\n", file_get_contents($path));
    }

    #[Test]
    public function xmlRoundTripPreservesAttributesTextAndRepetition(): void
    {
        $source = $this->file('in.xml', '<items><item id="1"><tag>a</tag><tag>b</tag><price cur="BRL">9.90</price></item></items>');
        $out    = $this->dir . '/out.xml';
        $sink   = new XmlSink($out, new XmlLayout('items', 'item'));
        $sink->open();
        foreach ($this->drain(new XmlSource($source)) as $record) {
            $sink->write($record);
        }
        $sink->close();
        $sink->close(); // idempotent

        self::assertSame(
            $this->drain(new XmlSource($source))[0]->payload(),
            $this->drain(new XmlSource($out))[0]->payload(),
        );
    }

    #[Test]
    public function xmlSinkKeepsDocumentWellFormedWhenARecordFails(): void
    {
        $out  = $this->dir . '/safe.xml';
        $sink = new XmlSink($out);
        $sink->open();
        $sink->write(new ImmutableRecord(0, ['first name' => 'Ann']));
        try {
            $sink->write(new ImmutableRecord(1, ['@bad attr' => 'x', 'v' => 1]));
            self::fail('invalid attribute name must fail');
        } catch (SinkException) {
        }
        $sink->close();

        $doc = new \DOMDocument();
        self::assertTrue($doc->load($out));
        self::assertStringContainsString('<item key="first name">Ann</item>', (string) file_get_contents($out));
    }

    #[Test]
    public function branchSinkSharedSinkIsOpenedOnceAndCountedOnce(): void
    {
        $path   = $this->dir . '/shared.csv';
        $shared = new CsvSink($path);
        $other  = new ArraySink();
        $branch = BranchSink::pairs([
            [static fn($r): bool => $r->payload()['n'] === 1, $shared],
            [static fn($r): bool => $r->payload()['n'] === 2, $other],
            [static fn($r): bool => true, $shared],
        ]);

        $branch->open();
        foreach ([1, 2, 3] as $i => $n) {
            $branch->write(new ImmutableRecord($i, ['n' => $n]));
        }
        $branch->close();

        self::assertSame("n\n1\n3\n", file_get_contents($path));
        self::assertSame(3, $branch->writtenCount());
    }

    #[Test]
    public function valueFormatterRejectsUnrepresentableValues(): void
    {
        self::assertSame('{"a":[1,2]}', ValueFormatter::toText(['a' => [1, 2]]));
        $this->expectException(SinkException::class);
        ValueFormatter::toText(new \stdClass());
    }
}
