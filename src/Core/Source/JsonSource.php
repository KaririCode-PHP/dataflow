<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceException;

/**
 * JSON Lines (default) or JSON-array reader.
 *
 * MODES
 * -----
 * - JSONL (arrayMode: false): streamed line by line, O(1) memory. Blank
 *   lines are skipped; a line that is not valid JSON is emitted as a
 *   dead-lettered poison record whose payload is the raw line.
 * - JSON array (arrayMode: true): the whole document is decoded at once,
 *   O(file size) memory. The root must be a JSON array (list); anything
 *   else aborts the run (SourceException DF_5121).
 *
 * A UTF-8 BOM at the start of the file is ignored in both modes.
 *
 * Preconditions: the file exists (DF_5122).
 *
 * Thread-safety: opens its file when the cursor is consumed and closes it when
 * the cursor ends; one run at a time per instance.
 *
 * Side effects: open() checks that the file exists; iterating the cursor
 * opens it, reads it and closes it.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\JsonSource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $file = sys_get_temp_dir() . '/source-events.jsonl';
 * file_put_contents($file, '{"id":1}' . "\n" . 'not json' . "\n");
 * $sink = new ArraySink();
 *
 * $result = DataFlow::pipeline()->from(new JsonSource($file))->into($sink)->run();
 * unlink($file);
 *
 * assert($sink->payloads() === [['id' => 1]]);
 * assert($result->deadLetterCount === 1);   // the broken line does not stop the run
 * ```
 *
 * References: JSON Lines; RFC 8259, JSON.
 *
 * @see https://jsonlines.org/
 * @see https://www.rfc-editor.org/rfc/rfc8259
 * @since 4.0.0
 *
 * @api
 */
final class JsonSource implements Source
{
    private const string UTF8_BOM = "\xEF\xBB\xBF";

    public function __construct(
        private readonly string $path,
        private readonly bool $arrayMode = false,
    ) {}

    #[\Override]
    public function open(): void
    {
        if (!is_file($this->path)) {
            throw SourceFileNotFoundException::atPath($this->path);
        }
    }

    #[\Override]
    public function cursor(): DataCursor
    {
        return new DataCursor($this->arrayMode ? $this->generateFromArray() : $this->generateFromLines());
    }

    #[\Override]
    public function count(): ?int
    {
        return null;
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return 'json:' . basename($this->path);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generateFromLines(): \Generator
    {
        $handle = @fopen($this->path, 'r');

        if ($handle === false) {
            throw SourceReadFailedException::fileNotOpened($this->name());
        }

        try {
            $index = 0;
            $line  = 0;

            while (($raw = fgets($handle)) !== false) {
                ++$line;

                if ($line === 1 && str_starts_with($raw, self::UTF8_BOM)) {
                    $raw = substr($raw, 3);
                }

                $text = trim($raw);

                if ($text === '') {
                    continue;
                }

                try {
                    $payload = json_decode($text, associative: true, flags: \JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    yield (new ImmutableRecord($index++, $text))
                        ->withDeadLetter("invalid JSON on line {$line}: {$e->getMessage()}");
                    continue;
                }

                yield new ImmutableRecord($index++, $payload);
            }

            if (!feof($handle)) {
                throw SourceReadFailedException::afterLine($this->name(), $line);
            }
        } finally {
            fclose($handle);
        }
    }

    private function generateFromArray(): \Generator
    {
        $raw = @file_get_contents($this->path);

        if ($raw === false) {
            throw SourceReadFailedException::fileNotReadable($this->name());
        }

        if (str_starts_with($raw, self::UTF8_BOM)) {
            $raw = substr($raw, 3);
        }

        try {
            $document = json_decode($raw, associative: true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SourceReadFailedException::fromCause($this->name(), $e);
        }

        if (!is_array($document) || !array_is_list($document) || !str_starts_with(ltrim($raw), '[')) {
            throw SourceReadFailedException::notAnArray($this->name(), $document);
        }

        $index = 0;
        foreach ($document as $item) {
            yield new ImmutableRecord($index++, $item);
        }
    }
}
