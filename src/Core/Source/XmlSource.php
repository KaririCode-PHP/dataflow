<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceException;

/**
 * Streaming XML reader: one record per matching element, O(record) memory.
 *
 * XMLReader walks the document; each element whose local name equals
 * $recordElement (namespace-agnostic, so NF-e/SPED prefixes work) is
 * expanded into a DOM subtree, converted to an array, and then skipped
 * with next() so nested elements of the same name belong to their parent.
 *
 * ARRAY MAPPING (inverse of XmlSink)
 * ----------------------------------
 * - attributes          → '@name' keys
 * - text and CDATA      → '#text' (concatenated), collapsed to a scalar
 *                         when the element has no attributes or children
 * - repeated children   → list under the child name
 *
 * ERRORS
 * ------
 * libxml errors are collected (not emitted as warnings) and a malformed
 * document aborts the run with SourceException (DF_5121) instead of being
 * silently truncated. Network access while parsing is disabled
 * (LIBXML_NONET).
 *
 * Preconditions: ext-xmlreader; the file exists (DF_5122). External entities
 * and network access are disabled.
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
 * use KaririCode\DataFlow\Core\Source\XmlSource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $file = sys_get_temp_dir() . '/source-invoice.xml';
 * file_put_contents($file, '<invoice><det n="1"><sku>A-1</sku></det></invoice>');
 * $sink = new ArraySink();
 *
 * DataFlow::pipeline()->from(new XmlSource($file, recordElement: 'det'))->into($sink)->run();
 * unlink($file);
 *
 * assert($sink->payloads() === [['@n' => '1', 'sku' => 'A-1']]);
 * ```
 *
 * References: PHP manual, XMLReader; OWASP, XXE Prevention Cheat Sheet.
 *
 * @see https://www.php.net/manual/en/book.xmlreader.php
 * @see https://cheatsheetseries.owasp.org/cheatsheets/XML_External_Entity_Prevention_Cheat_Sheet.html
 * @since 4.1.0
 *
 * @api
 */
final class XmlSource implements Source
{
    public function __construct(
        private readonly string $filePath,
        private readonly string $recordElement = 'item',
    ) {}

    #[\Override]
    public function open(): void
    {
        if (!is_file($this->filePath)) {
            throw SourceFileNotFoundException::atPath($this->filePath);
        }

        if (!extension_loaded('xmlreader') || !extension_loaded('dom')) {
            throw SourceConfigurationException::xmlExtensionsMissing($this->name());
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
        return null;
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return 'xml:' . basename($this->filePath);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generate(): \Generator
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new \XMLReader();

        try {
            if (!@$reader->open(uri: $this->filePath, encoding: null, flags: \LIBXML_NONET)) {
                throw SourceReadFailedException::xmlNotOpened($this->name());
            }

            yield from $this->records($reader);

            $line = $this->lastLibxmlLine();

            if ($line !== null) {
                throw SourceReadFailedException::malformedXml($this->name(), $line);
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @return \Generator<int, ImmutableRecord> */
    private function records(\XMLReader $reader): \Generator
    {
        $index = 0;
        $more  = $reader->read();

        while ($more) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== $this->recordElement) {
                $more = $reader->read();
                continue;
            }

            yield new ImmutableRecord($index++, $this->nodeToArray($this->expand($reader)));

            $more = $reader->next(); // skip the subtree just consumed
        }
    }

    private function expand(\XMLReader $reader): \DOMNode
    {
        $node = @$reader->expand(new \DOMDocument()); // false on malformed content

        if ($node === false) {
            throw SourceReadFailedException::xmlElementNotExpanded($this->name(), $this->lastLibxmlLine());
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private function nodeToArray(\DOMNode $node): array
    {
        $result = self::attributesOf($node);
        $text   = '';

        /** @var \DOMNode $child Psalm types an element of a DOMNodeList as mixed (E-077). */
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === \XML_TEXT_NODE || $child->nodeType === \XML_CDATA_SECTION_NODE) {
                $text .= $child->nodeValue ?? '';
            } elseif ($child->nodeType === \XML_ELEMENT_NODE) {
                self::append(result: $result, name: $child->nodeName, value: $this->childValue($child));
            }
            // comments and processing instructions are ignored
        }

        $text = trim($text);

        if ($text !== '' || $result === []) {
            $result['#text'] = $text;
        }

        return $result;
    }

    /** @return array<string, mixed> attributes as "@name" => value */
    private static function attributesOf(\DOMNode $node): array
    {
        $result = [];

        /** @var \DOMAttr $attribute Psalm types an element of a DOMNamedNodeMap as mixed (E-077). */
        foreach ($node->attributes ?? [] as $attribute) {
            $result['@' . $attribute->nodeName] = $attribute->nodeValue;
        }

        return $result;
    }

    /** A child holding only text collapses to that text. */
    private function childValue(\DOMNode $child): mixed
    {
        $value = $this->nodeToArray($child);

        return count($value) === 1 && array_key_exists('#text', $value) ? $value['#text'] : $value;
    }

    /**
     * Repeated element names become a list, in document order.
     *
     * @param array<string, mixed> $result
     */
    private static function append(array &$result, string $name, mixed $value): void
    {
        if (!array_key_exists($name, $result)) {
            $result[$name] = $value;

            return;
        }

        $current       = $result[$name];
        $result[$name] = is_array($current) && array_is_list($current) && $current !== []
            ? [...$current, $value]
            : [$current, $value];
    }

    /** The line of the last libxml error, or null when there is none; its text never reaches a message (E-047). */
    private function lastLibxmlLine(): ?int
    {
        $errors = libxml_get_errors();

        return $errors === [] ? null : $errors[array_key_last($errors)]->line;
    }
}
