<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ProtocolException;

/**
 * Source failure of the Protocol family: a remote peer violated its protocol (HTTP edge: 400 or 502).
 *
 * Created only by its named factories below. Catch SourceException for every
 * source failure, or Contract\Exception\Protocol to handle the family at
 * an edge regardless of the component that threw it.
 *
 * Preconditions: created only through its named factories.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): the family, not the transport,
 * classifies the failure.
 *
 * Example:
 *
 *    catch (Protocol $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3
 * §8.4); kariricode/exception 2.0, the family bases; ADR-018, ADR-021.
 *
 * @since 5.1.0
 *
 * @api
 */
final class SourceProtocolException extends ProtocolException implements SourceException
{
    private function __construct(DfCode $code, public readonly ErrorKind $kind, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    /** A remote peer violated its protocol (HTTP status, malformed response body). */
    public static function protocolError(string $sourceName, string $detail): self
    {
        return new self(code: DfCode::SourceProtocolError, kind: ErrorKind::Protocol, message: "Source '{$sourceName}' protocol error: {$detail}");
    }
}
