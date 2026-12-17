<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\SourceNotFoundException;
use KaririCode\DataFlow\Exception\SourceRuntimeException;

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
 * Side effects: open() opens the file; iterating the cursor reads it;
 * close() releases the handle.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    new JsonSource('/data/events.jsonl')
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
            throw SourceNotFoundException::fileNotFound($this->path);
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
            throw SourceRuntimeException::readFailed($this->name(), 'file cannot be opened');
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
                throw SourceRuntimeException::readFailed($this->name(), "read failed after line {$line}");
            }
        } finally {
            fclose($handle);
        }
    }

    private function generateFromArray(): \Generator
    {
        $raw = @file_get_contents($this->path);

        if ($raw === false) {
            throw SourceRuntimeException::readFailed($this->name(), 'file cannot be read');
        }

        if (str_starts_with($raw, self::UTF8_BOM)) {
            $raw = substr($raw, 3);
        }

        try {
            $document = json_decode($raw, associative: true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SourceRuntimeException::readError($this->name(), $e);
        }

        if (!is_array($document) || !array_is_list($document)) {
            throw SourceRuntimeException::readFailed(
                $this->name(),
                'arrayMode requires a JSON array at the root, got ' . get_debug_type($document),
            );
        }

        $index = 0;
        foreach ($document as $item) {
            yield new ImmutableRecord($index++, $item);
        }
    }
}
