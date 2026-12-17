<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Configuration\XmlLayout;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SinkRuntimeException;
use KaririCode\DataFlow\Exception\SinkValidationException;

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
 * element in the output.
 *
 * SaveMode::Append is rejected (DF_5132): a well-formed document cannot be
 * extended by streaming without re-parsing it.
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
 *    new XmlSink('/out/items.xml', rootElement: 'items', recordElement: 'item')
 *
 * References: PHP manual, XMLWriter; W3C XML 1.0.
 *
 * @see https://www.php.net/manual/en/book.xmlwriter.php
 * @see https://www.w3.org/TR/xml/
 * @since 4.1.0
 *
 * @api
 */
final class XmlSink implements Sink
{
    private ?\XMLWriter $writer  = null;
    private bool        $ignored = false;
    private int         $written = 0;

    public function __construct(
        private readonly string $filePath,
        private readonly XmlLayout $layout = new XmlLayout(),
        private readonly SaveMode $saveMode = SaveMode::Overwrite,
    ) {}

    #[\Override]
    public function open(): void
    {
        if (!extension_loaded('xmlwriter')) {
            throw SinkConfigurationException::invalidConfiguration($this->name(), 'ext-xmlwriter is required');
        }

        if ($this->saveMode === SaveMode::Append) {
            throw SinkConfigurationException::invalidConfiguration(
                $this->name(),
                'SaveMode::Append is not supported; use Overwrite or write a new file and merge externally',
            );
        }

        $this->written = 0;
        $this->ignored = false;
        $exists        = is_file($this->filePath);

        if ($exists && $this->saveMode === SaveMode::ErrorIfExists) {
            throw SinkRuntimeException::ioFailed($this->name(), 'file already exists and SaveMode::ErrorIfExists is set');
        }

        if ($exists && $this->saveMode === SaveMode::IgnoreIfExists) {
            $this->ignored = true;
            return;
        }

        $writer = new \XMLWriter();

        if (!@$writer->openUri($this->filePath)) {
            throw SinkRuntimeException::ioFailed($this->name(), 'cannot open file for writing');
        }

        try {
            $writer->startDocument('1.0', $this->layout->encoding);
            $writer->startElement($this->layout->rootElement);
        } catch (\ValueError $e) {
            throw SinkConfigurationException::invalidConfiguration($this->name(), "invalid root element name: {$e->getMessage()}");
        }

        $this->writer = $writer;
    }

    #[\Override]
    public function write(DataRecord $record): void
    {
        if ($this->ignored) {
            return;
        }

        $writer = $this->writer;

        if ($writer === null) {
            throw SinkConfigurationException::notOpen($this->name());
        }

        $payload = $record->payload();
        $memory  = new \XMLWriter();
        $memory->openMemory();

        try {
            $this->writeNode(out: $memory, name: $this->layout->recordElement, value: is_array($payload) ? $payload : ['value' => $payload]);
        } catch (SinkException $e) {
            throw SinkValidationException::recordRejected(sinkName: $this->name(), recordIndex: $record->index(), reason: $e->getMessage());
        } catch (\Throwable $e) {
            throw SinkRuntimeException::writeFailed($this->name(), $e);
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
        if ($this->writer === null) {
            return;
        }

        $writer       = $this->writer;
        $this->writer = null;

        $writer->endElement(); // </rootElement>

        if (!$writer->endDocument()) {
            throw SinkRuntimeException::ioFailed($this->name(), 'could not finish the document');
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
            $out->text(ValueFormatter::toText($value));
        }

        $out->endElement();
    }

    /** Keys that are not valid XML names are written as <item key="...">. */
    private static function startElement(\XMLWriter $out, string $name): void
    {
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
                throw SinkValidationException::unsupportedValue("array in attribute '{$key}'");
            }

            $out->writeAttribute(substr($key, 1), ValueFormatter::toText($child));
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
                $out->text(ValueFormatter::toText($child));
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
