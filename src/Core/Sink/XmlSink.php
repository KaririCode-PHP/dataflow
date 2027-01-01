<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Exception\UnwritableRecordException;
use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\DataFlow\Exception\UnsupportedValueException;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Exception\SinkWriteFailedException;
use KaririCode\DataFlow\Configuration\XmlLayout;
use KaririCode\DataFlow\Contract\CheckpointAwareSink;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;

/**
 * Streaming XML writer; the inverse mapping of XmlSource.
 *
 * ARRAY MAPPING
 * -------------
 * - '@name' keys        → attributes of the enclosing element
 * - '#text'             → text content
 * - list under a key    → the element repeated once per item
 * - integer keys        → <item> elements
 * - invalid XML names   → <item key="original name"> (lossless)
 * - scalar payload      → <record><value>…</value></record>
 * Values are rendered by ValueFormatter.
 *
 * ATOMIC RECORDS
 * --------------
 * Each record is serialized into an in-memory XMLWriter first and only
 * then appended to the document, so a record that fails (for example an
 * invalid attribute name) raises SinkException without leaving an open
 * element in the output. A character that XML 1.0 excludes, such as a null
 * byte, or a text that is not UTF-8 fails its record in the same way.
 *
 * SaveMode::Append is rejected (DF_5132): a well-formed document cannot be
 * extended by streaming without re-parsing it. For the same reason a run with
 * a checkpoint starts this sink, and the whole pipeline, from the beginning
 * after a crash (ADR-023).
 *
 * Preconditions: write() only between open() and close() (DF_5134; see
 * isOpen()); the target directory exists. SaveMode::Append is not supported
 * (DF_5132).
 *
 * Thread-safety: holds a file handle and a write buffer between open() and
 * close(); one run at a time per instance, and never two sinks on the same
 * file.
 *
 * Side effects: open() creates or truncates the file according to the
 * SaveMode; each record is written as one element; close() completes the
 * document.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\XmlLayout;
 * use KaririCode\DataFlow\Core\Sink\XmlSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $file = sys_get_temp_dir() . '/sink-orders.xml';
 * $sink = new XmlSink($file, new XmlLayout(rootElement: 'orders', recordElement: 'order'));
 *
 * $orders = new ArraySource([['@id' => '42', 'total' => '99.90']]);
 * DataFlow::pipeline()->from($orders)->into($sink)->run();
 * $xml = (string) file_get_contents($file);
 * unlink($file);
 *
 * assert(str_contains($xml, '<order id="42"><total>99.90</total></order>'));
 * ```
 *
 * References: PHP manual, XMLWriter; W3C XML 1.0.
 *
 * @see https://www.php.net/manual/en/book.xmlwriter.php
 * @see https://www.w3.org/TR/xml/
 * @since 4.1.0
 *
 * @api
 */
final class XmlSink implements CheckpointAwareSink
{
    private readonly OutputFile $file;
    private ?\XMLWriter $writer  = null;
    private bool        $ignored = false;
    private int         $written = 0;

    public function __construct(
        private readonly string $filePath,
        private readonly XmlLayout $layout = new XmlLayout(),
        private readonly SaveMode $saveMode = SaveMode::Overwrite,
    ) {
        $this->file = new OutputFile($filePath, $this->name());
    }

    #[\Override]
    public function open(): void
    {
        $this->openAs($this->saveMode);
    }

    private function openAs(SaveMode $mode): void
    {
        if (!extension_loaded('xmlwriter')) {
            throw SinkConfigurationException::xmlWriterMissing($this->name());
        }

        if ($mode === SaveMode::Append) {
            throw SinkConfigurationException::appendUnsupported($this->name());
        }

        $this->written = 0;
        $this->ignored = false;
        $exists        = is_file($this->filePath);

        if ($exists && $mode === SaveMode::ErrorIfExists) {
            throw SinkIoFailedException::fileExists($this->name());
        }

        if ($exists && $mode === SaveMode::IgnoreIfExists) {
            $this->ignored = true;
            return;
        }

        $writer = new \XMLWriter();

        if (!@$writer->openUri($this->filePath)) {
            throw SinkIoFailedException::fileNotOpened($this->name());
        }

        try {
            $writer->startDocument('1.0', $this->layout->encoding);
            $writer->startElement($this->layout->rootElement);
        } catch (\ValueError $e) {
            throw SinkConfigurationException::invalidRootElement($this->name(), $e);
        }

        $this->writer = $writer;
    }

    #[\Override]
    public function position(): ?array
    {
        return $this->ignored ? null : $this->file->position();
    }

    /** A document cannot be continued, so a run after an interrupted one starts from the beginning, unless it leaves the file alone. */
    #[\Override]
    public function canResume(array $position): bool
    {
        return $position === OutputFile::IGNORED && $this->saveMode === SaveMode::IgnoreIfExists && is_file($this->filePath);
    }

    #[\Override]
    public function resume(array $position): void
    {
        if (!$this->canResume($position)) {
            throw SinkConfigurationException::appendUnsupported($this->name());
        }

        $this->open();
    }

    /**
     * The document that the interrupted run left cut is no document to keep. A file that is shorter than the
     * checkpoint says is not that document: the SaveMode decides.
     */
    #[\Override]
    public function restart(array $position): void
    {
        $this->openAs($this->file->holds($position) && $this->saveMode !== SaveMode::Append ? SaveMode::Overwrite : $this->saveMode);
    }

    #[\Override]
    public function write(DataRecord $record): void
    {
        if ($this->ignored) {
            return;
        }

        $writer = $this->writer;

        if ($writer === null) {
            throw SinkNotOpenException::named($this->name());
        }

        $payload = $record->payload();
        $memory  = new \XMLWriter();
        $memory->openMemory();

        try {
            $this->writeNode(out: $memory, name: $this->layout->recordElement, value: is_array($payload) ? $payload : ['value' => $payload]);
        } catch (SinkException $e) {
            throw UnwritableRecordException::notXmlWritable(sinkName: $this->name(), recordIndex: $record->index(), previous: $e);
        } catch (\Throwable $e) {
            throw SinkWriteFailedException::forSink($this->name(), $e);
        }

        $writer->writeRaw($memory->outputMemory());
        ++$this->written;
    }

    #[\Override]
    public function flush(): void
    {
        $this->writer?->flush();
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

        if ($this->writer === null) {
            return;
        }

        $writer       = $this->writer;
        $this->writer = null;

        $writer->endElement(); // </rootElement>

        if (!$writer->endDocument()) {
            throw SinkIoFailedException::documentNotFinished($this->name());
        }

        $writer->flush();
    }

    #[\Override]
    public function name(): string
    {
        return 'xml:' . basename($this->filePath);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** Element for $value: scalars as text, arrays as attributes (@key), #text and children. */
    private function writeNode(\XMLWriter $out, string $name, mixed $value): void
    {
        self::startElement($out, $name);

        if (is_array($value)) {
            self::writeAttributes($out, $value);
            $this->writeChildren($out, $value);
        } else {
            $out->text(self::characters($value));
        }

        $out->endElement();
    }

    /** Keys that are not valid XML names are written as <item key="...">. */
    private static function startElement(\XMLWriter $out, string $name): void
    {
        $name = self::characters($name); // XMLWriter would cut a name at a null byte

        try {
            $out->startElement($name);
        } catch (\ValueError) {
            $out->startElement('item');
            $out->writeAttribute('key', $name);
        }
    }

    /** @param array<array-key, mixed> $value */
    private static function writeAttributes(\XMLWriter $out, array $value): void
    {
        foreach ($value as $key => $child) {
            if (!self::isAttribute($key)) {
                continue;
            }

            if (is_array($child)) {
                throw UnsupportedValueException::arrayInAttribute($key);
            }

            $out->writeAttribute(self::characters(substr($key, 1)), self::characters($child));
        }
    }

    /** @param array<array-key, mixed> $value */
    private function writeChildren(\XMLWriter $out, array $value): void
    {
        foreach ($value as $key => $child) {
            if (self::isAttribute($key)) {
                continue;
            }

            if ($key === '#text') {
                $out->text(self::characters($child));
            } elseif (is_string($key) && is_array($child) && $child !== [] && array_is_list($child)) {
                $this->writeRepeated(out: $out, name: $key, items: $child);
            } else {
                $this->writeNode(out: $out, name: is_int($key) ? 'item' : $key, value: $child);
            }
        }
    }

    /** @param list<mixed> $items one element per item, all named $name */
    private function writeRepeated(\XMLWriter $out, string $name, array $items): void
    {
        foreach ($items as $item) {
            $this->writeNode(out: $out, name: $name, value: $item);
        }
    }

    /** Text of $value, refused when XML 1.0 (§2.2) has no way to write one of its characters. */
    private static function characters(mixed $value): string
    {
        $text = ValueFormatter::toText($value);

        // false, for a text that is not UTF-8, is refused too
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $text) !== 0) {
            throw UnsupportedValueException::notXmlCharacters();
        }

        return $text;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $key
     * @psalm-assert-if-true non-empty-string $key
     */
    private static function isAttribute(int|string $key): bool
    {
        return is_string($key) && strlen($key) > 1 && $key[0] === '@';
    }

    /** canX companion of the write() state guard (DF_5134). */
    public function isOpen(): bool
    {
        return $this->writer !== null || $this->ignored;
    }
}
