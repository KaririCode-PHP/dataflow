<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A source that failed to open.
 *
 * The failure is the previous exception; the source is `$sourceName`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5120 (DfCode::SourceOpenFailed). It
 * implements SourceException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\Exception\SourceOpenFailedException;
 *
 * // the named constructor, for a source of yours that cannot connect
 * $cause = new RuntimeException('connection refused');
 * $failure = SourceOpenFailedException::forSource('orders', $cause);
 *
 * assert($failure->sourceName === 'orders' && $failure->getPrevious() === $cause);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SourceOpenFailedException extends RuntimeException implements SourceException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The source that failed to open. */
    public private(set) string $sourceName = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SourceOpenFailed, message: $message, previous: $previous);
    }

    public static function forSource(string $sourceName, \Throwable $cause): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' failed to open.', $cause);
        $failure->sourceName = $sourceName;

        return $failure;
    }
}
