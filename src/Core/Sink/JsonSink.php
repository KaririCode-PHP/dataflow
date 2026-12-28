<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Exception\UnwritableRecordException;
use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Contract\CheckpointAwareSink;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;

/**
 * Buffered JSON Lines writer: one JSON document per line.
 *
 * Payloads are normalized by ValueFormatter (DateTime → ISO-8601, pure
 * enums → name) and encoded when write() is called, so an unencodable
 * record fails with its own index. flush() appends the buffered lines and
 * fflush()es the stream; short writes raise SinkException (DF_5131).
 *
 * SaveMode: Overwrite (default), Append, IgnoreIfExists, ErrorIfExists. A
 * run that resumes from a checkpoint appends to the file of the earlier run
 * in every mode.
 *
 * Preconditions: write() only between open() and close() (DF_5134; see
 * isOpen()); the target directory exists.
 *
 * Thread-safety: holds a file handle and a write buffer between open() and
 * close(); one run at a time per instance, and never two sinks on the same
 * file.
 *
 * Side effects: open() creates, truncates or appends to the file according
 * to the SaveMode (IgnoreIfExists then writes nothing); flush() and close()
 * write the buffered lines.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\JsonSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $file = sys_get_temp_dir() . '/sink-events.jsonl';
 * $events = new ArraySource([['id' => 1, 'at' => new DateTimeImmutable('2026-03-01 12:00 UTC')]]);
 *
 * DataFlow::pipeline()->from($events)->into(new JsonSink($file))->run();
 * $line = file_get_contents($file);
 * unlink($file);
 *
 * assert($line === '{"id":1,"at":"2026-03-01T12:00:00+00:00"}' . "\n");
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
final class JsonSink implements CheckpointAwareSink
{
    /** @var resource|null */
    private mixed $handle = null;

    /** @var list<string> */
    private array $buffer = [];

    private bool $ignored = false;
    private int $written = 0;

    public function __construct(
        private readonly string   $path,
        private readonly int      $jsonFlags = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES,
        private readonly SaveMode $saveMode  = SaveMode::Overwrite,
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
        $this->written = 0;
        $this->ignored = false;

        $exists = is_file($this->path) && filesize($this->path) > 0;

        if ($exists && $mode === SaveMode::ErrorIfExists) {
            throw SinkIoFailedException::fileExists($this->name());
        }

        if ($exists && $mode === SaveMode::IgnoreIfExists) {
            $this->ignored = true;
            return;
        }

        $handle = @fopen($this->path, $exists && $mode === SaveMode::Append ? 'a' : 'w');

        if ($handle === false) {
            throw SinkIoFailedException::fileNotOpened($this->name());
        }

        $this->handle = $handle;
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

        try {
            $line = json_encode(
                ValueFormatter::normalize($record->payload()),
                $this->jsonFlags | \JSON_THROW_ON_ERROR,
            );
        } catch (\JsonException $e) {
            throw UnwritableRecordException::notJsonEncodable(sinkName: $this->name(), recordIndex: $record->index(), previous: $e);
        }

        // Unreachable with JSON_THROW_ON_ERROR; states the contract for the type checkers.
        if (!is_string($line)) {
            throw UnwritableRecordException::notJsonEncodable(sinkName: $this->name(), recordIndex: $record->index());
        }

        $this->buffer[] = $line;
    }

    #[\Override]
    public function flush(): void
    {
        $handle = $this->handle;

        if ($handle === null || $this->buffer === []) {
            return;
        }

        $chunk = implode("\n", $this->buffer) . "\n";
        $bytes = fwrite($handle, $chunk);

        if ($bytes !== strlen($chunk) || !fflush($handle)) {
            throw SinkIoFailedException::shortWrite($this->name());
        }

        $this->written += count($this->buffer);
        $this->buffer   = [];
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
        return 'json:' . basename($this->path);
    }

    /** canX companion of the write() state guard (DF_5134). */
    public function isOpen(): bool
    {
        return $this->handle !== null || $this->ignored;
    }
}
