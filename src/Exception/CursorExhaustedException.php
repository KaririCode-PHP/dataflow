<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A read of the current record of a cursor that has none left.
 *
 * Check valid() before current().
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind StateGuard, code 5124 (DfCode::CursorExhausted). It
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
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Enum\ErrorKind;
 * use KaririCode\DataFlow\Exception\CursorExhaustedException;
 *
 * $cursor = new ArraySource([])->cursor();
 * try {
 *     $cursor->current();
 * } catch (CursorExhaustedException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->kind === ErrorKind::StateGuard);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class CursorExhaustedException extends ConfigurationException implements SourceException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::StateGuard;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::CursorExhausted, message: $message, previous: $previous);
    }

    public static function currentCalled(): self
    {
        return new self('current() called on an exhausted cursor; check valid() first.');
    }
}
