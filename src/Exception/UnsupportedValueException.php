<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ValidationException;

/**
 * A value a text sink cannot represent.
 *
 * The type is `$type`, never the value.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Validation, kind Validation, code 5133 (DfCode::UnsupportedValue). It
 * implements SinkException, so one catch takes every failure of the
 * component.
 *
 * Preconditions: built only by its named constructors; a message never
 * repeats a value of a record (E-047).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): the family, not the transport,
 * classifies the failure.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ValueFormatter;
 * use KaririCode\DataFlow\Exception\UnsupportedValueException;
 *
 * try {
 *     ValueFormatter::toText(new stdClass());
 * } catch (UnsupportedValueException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->type === 'stdClass');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class UnsupportedValueException extends ValidationException implements SinkException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Validation;

    /** The type of the value. */
    public private(set) string $type = '';

    /** The XML attribute that holds an array, for arrayInAttribute(). */
    public private(set) ?string $attribute = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::UnsupportedValue, message: $message, previous: $previous);
    }

    public static function ofType(string $type): self
    {
        $failure = new self('A value of type ' . $type . ' cannot be represented as text.');
        $failure->type = $type;

        return $failure;
    }

    public static function notJsonEncodable(?\Throwable $previous = null): self
    {
        $failure = new self('An array that is not JSON-encodable cannot be represented as text.', $previous);
        $failure->type = 'array';

        return $failure;
    }

    public static function notXmlCharacters(): self
    {
        $failure = new self('A text with a character that XML 1.0 excludes, or one that is not UTF-8, cannot be written as XML.');
        $failure->type = 'string';

        return $failure;
    }

    public static function arrayInAttribute(string $attribute): self
    {
        $failure = new self('An array cannot be written as the XML attribute ' . self::quote($attribute) . '.');
        $failure->type = 'array';
        $failure->attribute = $attribute;

        return $failure;
    }
}
