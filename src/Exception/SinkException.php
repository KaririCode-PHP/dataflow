<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;

/**
 * Sink emission failures (DF_5130-DF_5139).
 *
 * Sinks MUST NOT drop data silently: any record or field that cannot be
 * represented in the destination format raises a SinkException, which
 * aborts the run.
 *
 * Preconditions: Created only through the named factories (Spec V4.3 §8);
 * messages never echo record values (E-047).
 *
 * Concrete instances are final subclasses, one per kariricode/contract
 * exception family (ADR-018); catch this class for every sink failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    throw SinkException::notOpen($this->name());
 *
 * @since 4.0.0
 */
abstract class SinkException extends DataFlowException
{
    public const int WRITE_FAILED          = 5130;
    public const int FLUSH_FAILED          = 5131;
    public const int INVALID_CONFIGURATION = 5132;
    public const int UNSUPPORTED_VALUE     = 5133;
    public const int NOT_OPEN              = 5134;

    public static function writeFailed(string $sinkName, \Throwable $cause): self
    {
        return SinkRuntimeException::make(self::WRITE_FAILED, ErrorKind::Runtime, "Sink '{$sinkName}' write failed: {$cause->getMessage()}", $cause);
    }

    public static function recordRejected(string $sinkName, int $recordIndex, string $reason): self
    {
        return SinkValidationException::make(self::WRITE_FAILED, ErrorKind::Validation, "Sink '{$sinkName}' cannot write record #{$recordIndex}: {$reason}");
    }

    public static function flushFailed(string $sinkName, \Throwable $cause): self
    {
        return SinkRuntimeException::make(self::FLUSH_FAILED, ErrorKind::Runtime, "Sink '{$sinkName}' flush failed: {$cause->getMessage()}", $cause);
    }

    public static function ioFailed(string $sinkName, string $detail): self
    {
        return SinkRuntimeException::make(self::FLUSH_FAILED, ErrorKind::Runtime, "Sink '{$sinkName}' I/O failed: {$detail}");
    }

    public static function invalidConfiguration(string $sinkName, string $detail): self
    {
        return SinkConfigurationException::make(self::INVALID_CONFIGURATION, ErrorKind::Configuration, "Sink '{$sinkName}' misconfigured: {$detail}");
    }

    public static function unsupportedValue(string $type): self
    {
        return SinkValidationException::make(self::UNSUPPORTED_VALUE, ErrorKind::Validation, "Value of type {$type} cannot be represented as text.");
    }

    /** State guard: write() before open() or after close(); canX companion: isOpen(). */
    public static function notOpen(string $sinkName): self
    {
        return SinkConfigurationException::make(self::NOT_OPEN, ErrorKind::StateGuard, "Sink '{$sinkName}' is not open; call open() first (see isOpen()).");
    }
}
