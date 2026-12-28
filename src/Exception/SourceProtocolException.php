<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ProtocolException;

/**
 * An HTTP source whose server answered outside the protocol the source
 * follows.
 *
 * Each named constructor states one rule; the source is `$sourceName`, the
 * status `$status`, and the URL stays out of the message.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Protocol, kind Protocol, code 5125 (DfCode::SourceProtocolError). It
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
 * use KaririCode\DataFlow\Enum\ErrorKind;
 * use KaririCode\DataFlow\Exception\SourceProtocolException;
 *
 * // HttpSource throws this when the server answers 503
 * $failure = SourceProtocolException::statusNotOk('http:api.example.com', 503);
 *
 * assert($failure->status === 503 && $failure->kind === ErrorKind::Protocol);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SourceProtocolException extends ProtocolException implements SourceException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Protocol;

    /** The source that read the answer. */
    public private(set) string $sourceName = '';

    /** The HTTP status, for statusNotOk(). */
    public private(set) ?int $status = null;

    /** The page the pagination did not advance past, for paginationStalled(). */
    public private(set) ?int $page = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SourceProtocolError, message: $message, previous: $previous);
    }

    public static function paginationStalled(string $sourceName, int $page): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " protocol error: the pagination did not advance past page {$page}.");
        $failure->sourceName = $sourceName;
        $failure->page = $page;

        return $failure;
    }

    public static function cursorRepeated(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' protocol error: the pagination cursor repeated.');
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function invalidJsonBody(string $sourceName, ?\Throwable $previous = null): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' protocol error: the body is not valid JSON.', $previous);
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function statusNotOk(string $sourceName, int $status): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " protocol error: the server answered HTTP {$status}.");
        $failure->sourceName = $sourceName;
        $failure->status = $status;

        return $failure;
    }
}
