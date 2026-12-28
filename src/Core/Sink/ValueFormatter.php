<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Exception\UnsupportedValueException;
use KaririCode\DataFlow\Exception\SinkException;

/**
 * Converts payload values into the textual forms used by file sinks.
 *
 * toText() (CSV cells, XML text/attributes):
 *   null → '' · bool → 'true'/'false' · int/float → decimal string ·
 *   DateTimeInterface → ATOM (ISO-8601) · BackedEnum → value ·
 *   UnitEnum → name · Stringable → string · array → compact JSON
 *   Any other value raises SinkException (DF_5133) instead of being dropped.
 *
 * normalize() (JSON output): converts DateTimeInterface to ATOM and pure
 * enums to their name, recursively, so json_encode() never emits PHP
 * internals such as {"date": ..., "timezone_type": 3}.
 *
 * Preconditions: values are null, scalars, DateTimeInterface (ATOM), enums,
 * Stringable or JSON-encodable arrays; anything else raises DF_5133.
 *
 * Thread-safety: stateless static functions; safe from any context.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ValueFormatter;
 *
 * assert(ValueFormatter::toText(null) === '');
 * assert(ValueFormatter::toText(false) === 'false');
 * assert(ValueFormatter::toText(new DateTimeImmutable('2026-01-15 UTC')) === '2026-01-15T00:00:00+00:00');
 * assert(ValueFormatter::toText(['sku' => 'A-1']) === '{"sku":"A-1"}');
 * ```
 *
 * References: SPEC-001 §12 (sinks).
 *
 * @since 4.2.0
 *
 * @api
 */
final class ValueFormatter
{
    private const int JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE
        | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION;

    private function __construct() {}

    /** @throws SinkException DF_5133 when the value has no textual form */
    public static function toText(mixed $value): string
    {
        return match (true) {
            $value === null                       => '',
            is_string($value)                     => $value,
            is_bool($value)                       => $value ? 'true' : 'false',
            is_int($value), is_float($value)      => (string) $value,
            $value instanceof \DateTimeInterface  => $value->format(\DateTimeInterface::ATOM),
            $value instanceof \BackedEnum         => (string) $value->value,
            $value instanceof \UnitEnum           => $value->name,
            $value instanceof \Stringable         => (string) $value,
            is_array($value)                      => self::json($value),
            default                               => throw UnsupportedValueException::ofType(get_debug_type($value)),
        };
    }

    public static function normalize(mixed $value): mixed
    {
        return match (true) {
            is_array($value)                                                => array_map(self::normalize(...), $value),
            $value instanceof \DateTimeInterface                            => $value->format(\DateTimeInterface::ATOM),
            $value instanceof \UnitEnum && !$value instanceof \BackedEnum   => $value->name,
            default                                                         => $value,
        };
    }

    /** @param array<array-key, mixed> $value */
    private static function json(array $value): string
    {
        try {
            return json_encode(self::normalize($value), self::JSON_FLAGS);
        } catch (\JsonException $e) {
            throw UnsupportedValueException::notJsonEncodable($e);
        }
    }
}
