<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Exception\UnwritableRecordException;
use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Contract\CheckpointAwareSink;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;

/**
 * Buffered CSV writer with fixed columns (Python csv.DictWriter semantics).
 *
 * COLUMNS
 * -------
 * The column list is fixed by the first record written (or, when appending
 * to a file that has a header, by that header). Every row is written in
 * that order: a missing field becomes '', and a field absent from the
 * header raises SinkException — CSV cannot represent it and the Sink
 * contract forbids dropping data. Shape records upstream with SelectStage.
 *
 * FORMAT
 * ------
 * RFC 4180 by default (escape ''), values rendered by ValueFormatter
 * (DateTime as ISO-8601, bool as true/false, arrays as JSON). Payloads
 * must be arrays. flush() writes buffered rows and fflush()es the stream;
 * every I/O failure raises SinkException (DF_5131).
 *
 * SaveMode: Overwrite (default), Append (header kept), IgnoreIfExists,
 * ErrorIfExists. A run that resumes from a checkpoint appends to the file of
 * the earlier run in every mode.
 *
 * Preconditions: write() only between open() and close() (DF_5134; see
 * isOpen()); the target directory exists. Append reuses the existing header
 * row.
 *
 * Thread-safety: holds a file handle and a write buffer between open() and
 * close(); one run at a time per instance, and never two sinks on the same
 * file.
 *
 * Side effects: open() creates, truncates or appends to the file according
 * to the SaveMode (IgnoreIfExists then writes nothing); flush() and close()
 * write the buffered rows.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\CsvSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $file = sys_get_temp_dir() . '/sink-customers.csv';
 * $sink = new CsvSink($file, escapeFormulas: true);
 *
 * DataFlow::pipeline()
 *     ->from(new ArraySource([['id' => 1, 'note' => '=1+1']]))
 *     ->into($sink)
 *     ->run();
 * $csv = file_get_contents($file);
 * unlink($file);
 *
 * assert($csv === "id,note\n1,'=1+1\n");
 * ```
 *
 * References: RFC 4180, CSV format; OWASP, CSV Injection.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4180
 * @see https://owasp.org/www-community/attacks/CSV_Injection
 * @since 4.0.0
 *
 * @api
 */
final class CsvSink implements CheckpointAwareSink
{
    private const string UTF8_BOM = "\xEF\xBB\xBF";

    /** @var resource|null */
    private mixed $handle = null;

    /** @var list<list<string>> */
    private array $buffer = [];

    /** @var list<array-key>|null */
    private ?array $columns = null;

    private bool $headerPending = false;
    private bool $ignored       = false;
    private int  $written       = 0;

    public function __construct(
        private readonly string $path,
        private readonly SaveMode $saveMode = SaveMode::Overwrite,
        private readonly CsvDialect $dialect = new CsvDialect(),
        private readonly bool $escapeFormulas = false,
    ) {}

    #[\Override]
    public function open(): void
    {
        $this->openAs($this->saveMode);
    }

    /** The checkpoint exists because an earlier run wrote this file: every SaveMode appends to it. */
    #[\Override]
    public function resume(): void
    {
        $this->openAs(SaveMode::Append);
    }

    #[\Override]
    public function canResume(): bool
    {
        return !$this->ignored;
    }

    private function openAs(SaveMode $mode): void
    {
        $this->buffer  = [];
        $this->columns = null;
        $this->written = 0;
        $this->ignored = false;

        $exists = is_file($this->path) && filesize($this->path) > 0;

        if ($exists && $this->keepsExistingFile($mode)) {
            $this->ignored = true;

            return;
        }

        $appending = $exists && $mode === SaveMode::Append;

        if ($appending && $this->dialect->header) {
            $this->columns = $this->readExistingHeader();
        }

        $handle = @fopen($this->path, $appending ? 'a' : 'w');

        if ($handle === false) {
            throw SinkIoFailedException::fileNotOpened($this->name());
        }

        $this->handle        = $handle;
        $this->headerPending = $this->dialect->header && !$appending;
    }

    /** SaveMode for an existing file: true leaves it untouched; ErrorIfExists aborts. */
    private function keepsExistingFile(SaveMode $mode): bool
    {
        return match ($mode) {
            SaveMode::ErrorIfExists  => throw SinkIoFailedException::fileExists($this->name()),
            SaveMode::IgnoreIfExists => true,
            default                  => false,
        };
    }

    #[\Override]
    public function write(DataRecord $record): void
    {
        if ($this->ignored) {
            return;
        }

        if ($this->handle === null) {
            throw SinkNotOpenException::named($this->name());
        }

        $payload = $record->payload();

        if (!is_array($payload)) {
            throw UnwritableRecordException::payloadNotAnArray(sinkName: $this->name(), recordIndex: $record->index(), payload: $payload);
        }

        $this->columns ??= array_keys($payload);
        $extra = array_diff_key($payload, array_flip($this->columns));

        if ($extra !== []) {
            throw UnwritableRecordException::fieldsNotInHeader(sinkName: $this->name(), recordIndex: $record->index(), fields: array_map(strval(...), array_keys($extra)));
        }

        $row = [];
        foreach ($this->columns as $column) {
            try {
                $row[] = $this->cell($payload[$column] ?? null);
            } catch (SinkException $e) {
                throw UnwritableRecordException::fieldNotWritable(sinkName: $this->name(), recordIndex: $record->index(), field: (string) $column, previous: $e);
            }
        }

        $this->buffer[] = $row;
    }

    #[\Override]
    public function flush(): void
    {
        $handle = $this->handle;

        if ($handle === null) {
            return;
        }

        if ($this->headerPending && $this->columns !== null) {
            $this->put($handle, array_map(static fn(int|string $c): string => (string) $c, $this->columns));
            $this->headerPending = false;
        }

        foreach ($this->buffer as $row) {
            $this->put($handle, $row);
            ++$this->written;
        }

        $this->buffer = [];

        if (!fflush($handle)) {
            throw SinkIoFailedException::flushFailed($this->name());
        }
    }

    #[\Override]
    public function writtenCount(): int
    {
        return $this->written;
    }

    #[\Override]
    public function close(): void
    {
        $this->ignored = false;

        $handle = $this->handle;

        if ($handle === null) {
            return;
        }

        try {
            $this->flush();
        } finally {
            fclose($handle);
            $this->handle = null;
        }
    }

    #[\Override]
    public function name(): string
    {
        return 'csv:' . basename($this->path);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * @param resource     $handle
     * @param list<string> $row
     */
    private function put(mixed $handle, array $row): void
    {
        if (fputcsv($handle, $row, $this->dialect->separator, $this->dialect->enclosure, $this->dialect->escape) === false) {
            throw SinkIoFailedException::rowNotWritten($this->name());
        }
    }

    /** @return list<string>|null */
    private function readExistingHeader(): ?array
    {
        $reader = @fopen($this->path, 'r');

        if ($reader === false) {
            throw SinkIoFailedException::headerNotRead($this->name());
        }

        try {
            $header = fgetcsv($reader, 0, $this->dialect->separator, $this->dialect->enclosure, $this->dialect->escape);
        } finally {
            fclose($reader);
        }

        if (!is_array($header) || $header === [null]) {
            return null;
        }

        $header = array_map(static fn(?string $h): string => $h ?? '', $header);
        if (str_starts_with($header[0], self::UTF8_BOM)) {
            $header[0] = substr($header[0], 3);
        }

        return $header;
    }

    /** canX companion of the write() state guard (DF_5134). */
    public function isOpen(): bool
    {
        return $this->handle !== null || $this->ignored;
    }

    /**
     * Text of one cell; with escapeFormulas, a non-numeric value starting with
     * = + - @ tab CR or NUL gets a leading single quote (OWASP CSV Injection).
     */
    private function cell(mixed $value): string
    {
        $text = ValueFormatter::toText($value);

        if (!$this->escapeFormulas || $text === '' || is_numeric($text)) {
            return $text;
        }

        return in_array($text[0], ['=', '+', '-', '@', "\t", "\r", "\0"], strict: true) ? "'" . $text : $text;
    }
}
