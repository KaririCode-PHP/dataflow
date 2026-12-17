<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ValidationException;

/**
 * Sink failure of the Validation family: a record or value was rejected (HTTP edge: 422).
 *
 * Created only by its named factories below. Catch SinkException for every
 * sink failure, or Contract\Exception\Validation to handle the family at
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
 *    catch (Validation $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3
 * §8.4); kariricode/exception 2.0, the family bases; ADR-018, ADR-021.
 *
 * @since 5.1.0
 *
 * @api
 */
final class SinkValidationException extends ValidationException implements SinkException
{
    private function __construct(DfCode $code, public readonly ErrorKind $kind, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function recordRejected(string $sinkName, int $recordIndex, string $reason): self
    {
        return new self(
            code: DfCode::SinkWriteFailed,
            kind: ErrorKind::Validation,
            message: "Sink '{$sinkName}' cannot write record #{$recordIndex}: {$reason}",
        );
    }

    public static function unsupportedValue(string $type): self
    {
        return new self(code: DfCode::UnsupportedValue, kind: ErrorKind::Validation, message: "Value of type {$type} cannot be represented as text.");
    }
}
