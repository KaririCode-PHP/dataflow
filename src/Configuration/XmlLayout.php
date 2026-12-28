<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Exception\SinkConfigurationException;

/**
 * Document layout written by XmlSink: root element, record element, encoding.
 *
 * Preconditions: element names are non-empty; XMLWriter rejects invalid
 * XML names when the sink opens (DF_5132).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\XmlLayout;
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Sink\XmlSink;
 *
 * $file = sys_get_temp_dir() . '/layout-items.xml';
 * $sink = new XmlSink($file, new XmlLayout(rootElement: 'items', recordElement: 'item'));
 * $sink->open();
 * $sink->write(new ImmutableRecord(0, ['sku' => 'A-1']));
 * $sink->close();
 * $xml = (string) file_get_contents($file);
 * unlink($file);
 *
 * assert(str_contains($xml, '<items><item><sku>A-1</sku></item></items>'));
 * ```
 *
 * References: W3C XML 1.0, Names.
 *
 * @see https://www.w3.org/TR/xml/#NT-Name
 * @since 5.0.0
 *
 * @api
 */
final readonly class XmlLayout
{
    public function __construct(
        public string $rootElement = 'records',
        public string $recordElement = 'record',
        public string $encoding = 'UTF-8',
    ) {
        if ($rootElement === '' || $recordElement === '') {
            throw SinkConfigurationException::xmlLayoutNamesEmpty();
        }
    }
}
