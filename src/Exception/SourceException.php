<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;

/**
 * Source ingestion failures (DF_5120-DF_5129).
 *
 * Source failures are not record-level: they abort the run. Malformed
 * individual records are instead emitted as dead-lettered "poison"
 * records and routed by the pipeline ErrorPolicy.
 *
 * Preconditions: Created only through the named factories (Spec V4.3 §8);
 * messages never echo record values (E-047).
 *
 * Concrete instances are final subclasses, one per kariricode/contract
 * exception family (ADR-018); catch this class for every source failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    throw SourceException::fileNotFound($path);
 *
 * @since 4.0.0
 */
abstract class SourceException extends DataFlowException
{
    public const int OPEN_FAILED           = 5120;
    public const int READ_ERROR            = 5121;
    public const int FILE_NOT_FOUND        = 5122;
    public const int INVALID_CONFIGURATION = 5123;
    public const int CURSOR_EXHAUSTED      = 5124;
    public const int PROTOCOL_ERROR        = 5125;

    public static function openFailed(string $sourceName, \Throwable $cause): self
    {
        return SourceRuntimeException::make(self::OPEN_FAILED, ErrorKind::Runtime, "Source '{$sourceName}' failed to open: {$cause->getMessage()}", $cause);
    }

    public static function readError(string $sourceName, \Throwable $cause): self
    {
        return SourceRuntimeException::make(self::READ_ERROR, ErrorKind::Runtime, "Source '{$sourceName}' read error: {$cause->getMessage()}", $cause);
    }

    public static function readFailed(string $sourceName, string $detail): self
    {
        return SourceRuntimeException::make(self::READ_ERROR, ErrorKind::Runtime, "Source '{$sourceName}' read error: {$detail}");
    }

    public static function fileNotFound(string $path): self
    {
        return SourceNotFoundException::make(self::FILE_NOT_FOUND, ErrorKind::NotFound, "Source file not found: {$path}");
    }

    public static function invalidConfiguration(string $sourceName, string $detail): self
    {
        return SourceConfigurationException::make(self::INVALID_CONFIGURATION, ErrorKind::Configuration, "Source '{$sourceName}' misconfigured: {$detail}");
    }

    public static function cursorExhausted(): self
    {
        return SourceConfigurationException::make(self::CURSOR_EXHAUSTED, ErrorKind::StateGuard, 'current() called on an exhausted cursor.');
    }

    /** A remote peer violated its protocol (HTTP status, malformed response body). */
    public static function protocolError(string $sourceName, string $detail): self
    {
        return SourceProtocolException::make(self::PROTOCOL_ERROR, ErrorKind::Protocol, "Source '{$sourceName}' protocol error: {$detail}");
    }
}
