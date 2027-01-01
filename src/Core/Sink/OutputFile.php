<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Exception\SinkIoFailedException;

/**
 * The file of a CsvSink or a JsonSink: whole lines or none, and its place in a checkpoint.
 *
 * write() takes all of its text or fails: after a short write (a full disk,
 * a quota) it cuts the file back to its length before the write.
 * position() names the file and its length; a resumed run compares both
 * before it continues, and removes a line that a killed process left cut.
 *
 * Preconditions: write() and flush() only between open() and close().
 *
 * Thread-safety: holds a file handle; one run at a time.
 *
 * Side effects: creates, truncates, appends to and cuts the file.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\OutputFile;
 *
 * $path = sys_get_temp_dir() . '/output-file.txt';
 * $file = new OutputFile($path, 'text:output-file.txt');
 * $file->open(append: false);
 * $file->write("1\n");
 * $position = $file->position();
 * $file->close();
 *
 * file_put_contents($path, "2\n3 is cut he", FILE_APPEND);
 * assert($file->holds($position));
 * $file->removeCutLine($position);
 * $lines = file_get_contents($path);
 * unlink($path);
 *
 * assert($lines === "1\n2\n");
 * ```
 *
 * References: ADR-023 (what a resumed run does to its sink).
 *
 * @since 8.2.0
 *
 * @internal
 */
final class OutputFile
{
    /** The position of a sink that leaves its file alone, beside those of the other sinks of a BranchSink. */
    public const array IGNORED = ['ignored' => true];

    /** @var resource|null */
    private mixed $handle = null;

    /** Whether the file that is appended to ends within a line. */
    private bool $lineIsOpen = false;

    public function __construct(
        private readonly string $path,
        private readonly string $sinkName,
    ) {}

    public function isOpen(): bool
    {
        return $this->handle !== null;
    }

    public function hasContent(): bool
    {
        return $this->length() > 0;
    }

    /** @throws SinkIoFailedException */
    public function open(bool $append): void
    {
        $handle = @fopen($this->path, $append ? 'a' : 'w');

        if ($handle === false) {
            throw SinkIoFailedException::fileNotOpened($this->sinkName);
        }

        $this->handle     = $handle;
        $this->lineIsOpen = $append && $this->endsWithinALine();
    }

    /**
     * The first text after a line that another program left without its line feed starts on a line of its own.
     *
     * @throws SinkIoFailedException when not all of $text was written
     */
    public function write(string $text): void
    {
        $handle = $this->handle;

        if ($handle === null || $text === '') {
            return;
        }

        $before = fstat($handle)['size'] ?? null;
        $text   = ($this->lineIsOpen ? "\n" : '') . $text;

        if (@fwrite($handle, $text) === strlen($text)) {
            $this->lineIsOpen = false;

            return;
        }

        if ($before !== null && @ftruncate($handle, max(0, $before))) {
            fseek($handle, $before);
        }

        throw SinkIoFailedException::shortWrite($this->sinkName);
    }

    /** @throws SinkIoFailedException */
    public function flush(): void
    {
        if ($this->handle !== null && !fflush($this->handle)) {
            throw SinkIoFailedException::flushFailed($this->sinkName);
        }
    }

    public function close(): void
    {
        $handle       = $this->handle;
        $this->handle = null;

        if ($handle !== null) {
            fclose($handle);
        }
    }

    // ── Checkpoint ───────────────────────────────────────────────────────

    /**
     * The file and its length now; the length is null for a target that is not a file.
     *
     * @return array{path: string, length: int|null}
     */
    public function position(): array
    {
        return ['path' => $this->identity(), 'length' => $this->length()];
    }

    /**
     * Whether $position was taken from this file.
     *
     * @param array<array-key, mixed> $position
     */
    public function matches(array $position): bool
    {
        return ($position['path'] ?? null) === $this->identity();
    }

    /**
     * Whether what was written up to $position is still here.
     *
     * @param array<array-key, mixed> $position
     */
    public function holds(array $position): bool
    {
        return $this->matches($position) && ($this->length() ?? 0) >= self::lengthOf($position);
    }

    /**
     * Cuts the file after its last whole line. What $position covers stays as it is.
     *
     * In CSV a line break inside an enclosure is part of its line.
     *
     * @param array<array-key, mixed> $position
     * @param CsvDialect|null         $csv     null for a file where every line break ends a line
     * @param int|null                $columns of the CSV file, when they are known
     *
     * @throws SinkIoFailedException when the cut line cannot be removed
     */
    public function removeCutLine(array $position, ?CsvDialect $csv = null, ?int $columns = null): void
    {
        $length = $this->length();

        if ($length === null || !is_int($position['length'] ?? null)) {
            return;
        }

        $end = $this->endOfWholeLines(from: self::lengthOf($position), csv: $csv, columns: $columns);

        if ($end === $length) {
            return;
        }

        $file = @fopen($this->path, 'r+');
        $cut  = $file !== false && @ftruncate($file, $end);

        if ($file !== false) {
            fclose($file);
        }

        if (!$cut) {
            throw SinkIoFailedException::fileNotOpened($this->sinkName);
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** @return int<0, max> */
    private function endOfWholeLines(int $from, ?CsvDialect $csv, ?int $columns): int
    {
        $file = @fopen($this->path, 'r');

        if ($file === false || fseek($file, $from) !== 0) {
            throw SinkIoFailedException::fileNotOpened($this->sinkName);
        }

        $end = $csv === null || $csv->escape === '' || $csv->escape === $csv->enclosure
            ? self::endOfLines(file: $file, from: $from, enclosure: $csv->enclosure ?? '')
            : self::endOfEscapedRows(file: $file, rows: new CsvRowEnds(dialect: $csv, columns: $columns, from: $from));
        fclose($file);

        return max(0, $end);
    }

    /** @param resource $file */
    private static function endOfLines(mixed $file, int $from, string $enclosure): int
    {
        $end      = $from;
        $at       = $from;
        $enclosed = false;

        while (($line = fgets($file)) !== false) {
            $at += strlen($line);

            // An enclosure in a cell is doubled, so an odd number enters or leaves one.
            if ($enclosure !== '' && substr_count($line, $enclosure) % 2 === 1) {
                $enclosed = !$enclosed;
            }

            if (!$enclosed && str_ends_with($line, "\n")) {
                $end = $at;
            }
        }

        return $end;
    }

    /** @param resource $file */
    private static function endOfEscapedRows(mixed $file, CsvRowEnds $rows): int
    {
        while (($line = fgets($file)) !== false) {
            $rows->read($line);
        }

        return $rows->end();
    }

    private function endsWithinALine(): bool
    {
        $length = $this->length() ?? 0;

        return $length > 0 && @file_get_contents($this->path, offset: $length - 1) !== "\n";
    }

    /** Its hash: a path can hold bytes that JSON refuses, and a checkpoint has no need of the name. */
    private function identity(): string
    {
        clearstatcache(true, $this->path);

        $real = realpath($this->path);

        return hash('sha256', $real === false ? $this->path : $real);
    }

    private function length(): ?int
    {
        clearstatcache(true, $this->path);

        return is_file($this->path) ? (int) filesize($this->path) : null;
    }

    /** @param array<array-key, mixed> $position */
    private static function lengthOf(array $position): int
    {
        $length = $position['length'] ?? null;

        return is_int($length) && $length > 0 ? $length : 0;
    }
}
