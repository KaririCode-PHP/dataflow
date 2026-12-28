<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\NotFoundException;

/**
 * A source file that does not exist.
 *
 * The path is `$path`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * NotFound, kind NotFound, code 5122 (DfCode::SourceFileNotFound). It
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
 * use KaririCode\DataFlow\Core\Source\JsonSource;
 * use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
 *
 * try {
 *     new JsonSource('/no/such/events.jsonl')->open();
 * } catch (SourceFileNotFoundException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->path === '/no/such/events.jsonl');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SourceFileNotFoundException extends NotFoundException implements SourceException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::NotFound;

    /** The file that does not exist. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SourceFileNotFound, message: $message, previous: $previous);
    }

    public static function atPath(string $path): self
    {
        $failure = new self('The source file ' . self::quote($path) . ' does not exist.');
        $failure->path = $path;

        return $failure;
    }
}
