<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\SourceNotFoundException;
use KaririCode\DataFlow\Exception\SourceRuntimeException;

/**
 * Streaming CSV reader: O(1) memory, one row per record.
 *
 * PARSING RULES
 * -------------
 * - RFC 4180 by default: the escape character is '' (quotes are escaped
 *   by doubling), matching Excel and the direction of PHP 8.4, which
 *   deprecates relying on the legacy '\\' escape.
 * - A UTF-8 BOM (as written by Excel) is stripped from the first cell.
 * - Blank lines are skipped.
 * - Duplicate header names abort the run (SourceException DF_5121): a
 *   dictionary row cannot hold both columns.
 * - A row whose field count differs from the header is emitted as a
 *   dead-lettered poison record whose payload is the raw field list, so
 *   no value is dropped or invented; the ErrorPolicy decides its fate.
 *
 * Values are strings; attach a PipelineSchema to coerce types.
 *
 * Preconditions: the file exists (DF_5122) and is readable (DF_5121); header
 * names are unique (DF_5121).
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
 *    new CsvSource('/data/users.csv', separator: ';')
 *
 * References: RFC 4180, CSV format.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4180
 * @since 4.0.0
 *
 * @api
 */
final class CsvSource implements Source
{
    private const string UTF8_BOM = "\xEF\xBB\xBF";

    public function __construct(
        private readonly string $path,
        private readonly CsvDialect $dialect = new CsvDialect(),
        private readonly int $skipRows = 0,
    ) {
        if ($skipRows < 0) {
            throw SourceConfigurationException::invalidConfiguration($this->name(), "skipRows must be >= 0, got {$skipRows}");
        }
    }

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
        return new DataCursor($this->generate());
    }

    #[\Override]
    public function count(): ?int
    {
        return null; // Counting would require a full pass over the file.
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return 'csv:' . basename($this->path);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generate(): \Generator
    {
        $handle = @fopen($this->path, 'r');

        if ($handle === false) {
            throw is_file($this->path)
                ? SourceRuntimeException::readFailed($this->name(), 'file is not readable')
                : SourceNotFoundException::fileNotFound($this->path);
        }

        try {
            yield from $this->rows($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource $handle
     * @return \Generator<int, ImmutableRecord>
     */
    private function rows($handle): \Generator
    {
        $headers = null;
        $row     = 0;
        $index   = 0;
        $dialect = $this->dialect;

        while (is_array($fields = fgetcsv($handle, 0, $dialect->separator, $dialect->enclosure, $dialect->escape))) {
            $fields = ++$row === 1 ? self::withoutBom($fields) : $fields;

            if ($row <= $this->skipRows || $fields === [null]) {
                continue; // skipped preamble or blank line
            }

            if ($dialect->header && $headers === null) {
                $headers = $this->validateHeaders($fields);
                continue;
            }

            yield $this->record(index: $index++, row: $row, fields: $fields, headers: $headers);
        }

        if (!feof($handle)) {
            throw SourceRuntimeException::readFailed($this->name(), "read failed after row {$row}");
        }
    }

    /**
     * @param list<string|null> $fields
     * @param list<string>|null $headers
     */
    private function record(int $index, int $row, array $fields, ?array $headers): ImmutableRecord
    {
        if ($headers === null) {
            return new ImmutableRecord($index, $fields);
        }

        if (count($fields) !== count($headers)) {
            return (new ImmutableRecord($index, $fields))->withDeadLetter(sprintf(
                'CSV row %d has %d fields but the header has %d',
                $row,
                count($fields),
                count($headers),
            ));
        }

        return new ImmutableRecord($index, array_combine($headers, $fields));
    }

    /**
     * @param  list<string|null> $fields
     * @return list<string|null>
     */
    private static function withoutBom(array $fields): array
    {
        $first = $fields[0] ?? null;

        if (is_string($first) && str_starts_with($first, self::UTF8_BOM)) {
            $fields[0] = substr($first, 3);
        }

        return $fields;
    }

    /**
     * @param list<string|null> $fields
     * @return list<string>
     */
    private function validateHeaders(array $fields): array
    {
        $headers    = array_map(static fn(?string $h): string => $h ?? '', $fields);
        $duplicates = array_unique(array_diff_assoc($headers, array_unique($headers)));

        if ($duplicates !== []) {
            throw SourceRuntimeException::readFailed(
                $this->name(),
                'duplicate header column(s): ' . implode(', ', $duplicates),
            );
        }

        return $headers;
    }
}
