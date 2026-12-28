<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Source;

use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Core\Source\JsonSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Source\JsonSource::class)]
final class JsonSourceTest extends TestCase
{
    #[Test]
    public function jsonlModeReadsOneObjectPerLine(): void
    {
        $path = $this->writeTempFile(
            '{"id":1,"name":"Alice"}' . "\n"
            . '{"id":2,"name":"Bob"}' . "\n"
            . '', // trailing newline is ignored
        );

        $source = new JsonSource($path);
        $source->open();

        $payloads = [];
        foreach ($source->cursor() as $record) {
            $payloads[] = $record->payload();
        }

        self::assertCount(2, $payloads);
        self::assertSame(['id' => 1, 'name' => 'Alice'], $payloads[0]);
        self::assertSame(['id' => 2, 'name' => 'Bob'], $payloads[1]);
        self::assertNull($source->count());
    }

    #[Test]
    public function jsonlModeEmitsMalformedLinesAsRawStrings(): void
    {
        $path = $this->writeTempFile('{"ok":true}' . "\n" . 'not-valid-json' . "\n");

        $source = new JsonSource($path);
        $source->open();

        $payloads = [];
        foreach ($source->cursor() as $record) {
            $payloads[] = $record->payload();
        }

        // Malformed line is emitted as raw string so ValidateStage can dead-letter it
        self::assertSame(['ok' => true], $payloads[0]);
        self::assertSame('not-valid-json', $payloads[1]);
    }

    #[Test]
    public function arrayModeReadsTopLevelArray(): void
    {
        $path = $this->writeTempFile(json_encode([
            ['id' => 1],
            ['id' => 2],
            ['id' => 3],
        ]));

        $source = new JsonSource($path, arrayMode: true);
        $source->open();

        $payloads = [];
        foreach ($source->cursor() as $record) {
            $payloads[] = $record->payload();
        }

        self::assertCount(3, $payloads);
        self::assertSame(['id' => 3], $payloads[2]);
    }

    #[Test]
    public function throwsForMissingFile(): void
    {
        $this->expectException(SourceException::class);

        $source = new JsonSource('/nonexistent/file.jsonl');
        $source->open();
    }

    #[Test]
    public function nameContainsFilename(): void
    {
        $path   = $this->writeTempFile('');
        $source = new JsonSource($path);

        self::assertStringStartsWith('json:', $source->name());
    }

    #[Test]
    public function leadingBomAndBlankLinesDoNotChangeRecordOrder(): void
    {
        $path = $this->writeTempFile("\xEF\xBB\xBF{\"id\":1}\n\n{\"id\":2}\n");
        $source = new JsonSource($path);
        $source->open();
        $records = iterator_to_array($source->cursor(), false);
        self::assertCount(2, $records);
        self::assertSame(['id' => 1], $records[0]->payload());
        self::assertSame(1, $records[1]->index());
        $source->close();
    }

    #[Test]
    public function arrayModeIgnoresLeadingBom(): void
    {
        $source = new JsonSource($this->writeTempFile("\xEF\xBB\xBF[1,2]"), arrayMode: true);
        $source->open();
        $records = iterator_to_array($source->cursor(), false);
        self::assertSame(1, $records[0]->payload());
        self::assertSame(2, $records[1]->payload());
        $source->close();
    }

    #[Test]
    public function arrayModeRejectsAnObjectRoot(): void
    {
        $source = new JsonSource($this->writeTempFile('{"id":1}'), arrayMode: true);
        $source->open();
        $this->expectException(SourceException::class);
        iterator_to_array($source->cursor(), false);
    }

    #[Group('fail-closed')]
    #[Test]
    public function arrayModeRejectsMalformedDocument(): void
    {
        $source = new JsonSource($this->writeTempFile('[1,'), arrayMode: true);
        $source->open();
        $this->expectException(SourceException::class);
        iterator_to_array($source->cursor(), false);
    }

    public static function nonArrayRoots(): iterable
    {
        yield 'empty object' => ['{}'];
        yield 'sequential numeric keys' => ['{"0":"first","1":"second"}'];
        yield 'scalar' => ['42'];
    }

    #[DataProvider('nonArrayRoots')]
    #[Group('fail-closed')]
    #[Test]
    public function arrayModeRejectsRootsThatAreNotJsonArrays(string $content): void
    {
        $source = new JsonSource($this->writeTempFile($content), arrayMode: true);
        $source->open();
        $this->expectException(SourceException::class);
        iterator_to_array($source->cursor());
    }

    #[Test]
    public function arrayModeAcceptsEmptyArrayAndWhitespace(): void
    {
        $source = new JsonSource($this->writeTempFile(" \n [ ] \n"), arrayMode: true);
        $source->open();
        self::assertSame([], iterator_to_array($source->cursor(), false));
        $source->close();
    }

    public static function sourceModes(): iterable
    {
        yield 'lines' => [false];
        yield 'array' => [true];
    }

    #[DataProvider('sourceModes')]
    #[Test]
    public function sourceFailsWhenFileDisappearsAfterOpen(bool $arrayMode): void
    {
        $path = $this->writeTempFile('[]');
        $source = new JsonSource($path, arrayMode: $arrayMode);
        $source->open();
        unlink($path);
        $this->expectException(SourceException::class);
        iterator_to_array($source->cursor());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function writeTempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'json_src_test_');
        file_put_contents($path, $content);
        $this->registerTeardown($path);
        return $path;
    }

    private array $tempFiles = [];

    private function registerTeardown(string $path): void
    {
        $this->tempFiles[] = $path;
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }
}
