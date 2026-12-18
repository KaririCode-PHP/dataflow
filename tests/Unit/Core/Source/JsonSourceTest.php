<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Source;

use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Core\Source\JsonSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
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
