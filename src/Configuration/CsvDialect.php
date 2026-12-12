<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Exception\SourceConfigurationException;

/**
 * CSV dialect shared by CsvSource and CsvSink: separator, enclosure, escape, header row.
 *
 * Defaults follow RFC 4180 (comma, double quote, no backslash escape).
 *
 * Preconditions: separator and enclosure are single, distinct bytes;
 * escape is empty or a single byte (DF_5123).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    new CsvDialect(separator: ';')
 *
 * References: RFC 4180, Common Format for CSV Files.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4180
 * @since 5.0.0
 *
 * @api
 */
final readonly class CsvDialect
{
    public function __construct(
        public string $separator = ',',
        public string $enclosure = '"',
        public string $escape = '',
        public bool $header = true,
    ) {
        if (strlen($separator) !== 1 || strlen($enclosure) !== 1 || strlen($escape) > 1 || $separator === $enclosure) {
            throw SourceConfigurationException::invalidConfiguration('csv', 'separator and enclosure must be distinct single bytes; escape must be empty or one byte');
        }
    }
}
