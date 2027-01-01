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
 * escape is empty or a single byte (DF_5123). Leave it empty for a file that
 * you write: a cell that ends in the escape character then looks like one that
 * goes on, to PHP's own fgetcsv() too.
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
 * use KaririCode\DataFlow\Configuration\CsvDialect;
 * use KaririCode\DataFlow\Core\Source\CsvSource;
 *
 * $file = sys_get_temp_dir() . '/dialect-orders.csv';
 * file_put_contents($file, "id;total\n1;99,90\n");
 *
 * $source = new CsvSource($file, new CsvDialect(separator: ';'));
 * $source->open();
 * $first = $source->cursor()->current();
 * unlink($file);
 *
 * assert($first->payload() === ['id' => '1', 'total' => '99,90']);
 * ```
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
            throw SourceConfigurationException::csvDialectInvalid();
        }
    }
}
