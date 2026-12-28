<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A file sink whose file could not be created, opened, written or finished.
 *
 * Each named constructor states one rule; the sink is `$sinkName`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5136 (DfCode::SinkIoFailed). It implements
 * SinkException, so one catch takes every failure of the component.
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
 * use KaririCode\DataFlow\Core\Sink\JsonSink;
 * use KaririCode\DataFlow\Enum\SaveMode;
 * use KaririCode\DataFlow\Exception\SinkIoFailedException;
 *
 * $file = sys_get_temp_dir() . '/io-orders.jsonl';
 * file_put_contents($file, "{}\n");
 * try {
 *     new JsonSink($file, saveMode: SaveMode::ErrorIfExists)->open();
 * } catch (SinkIoFailedException $e) {
 *     $refused = $e;
 * }
 * unlink($file);
 * assert(isset($refused) && $refused->sinkName === 'json:io-orders.jsonl');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SinkIoFailedException extends RuntimeException implements SinkException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The sink that failed. */
    public private(set) string $sinkName = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SinkIoFailed, message: $message, previous: $previous);
    }

    public static function fileExists(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: the file already exists and SaveMode::ErrorIfExists is set.');
        $failure->sinkName = $sinkName;

        return $failure;
    }

    public static function fileNotOpened(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: the file cannot be opened for writing.');
        $failure->sinkName = $sinkName;

        return $failure;
    }

    public static function shortWrite(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: a short write (disk full or stream closed).');
        $failure->sinkName = $sinkName;

        return $failure;
    }

    public static function documentNotFinished(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: the document could not be finished.');
        $failure->sinkName = $sinkName;

        return $failure;
    }

    public static function flushFailed(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: fflush() failed.');
        $failure->sinkName = $sinkName;

        return $failure;
    }

    public static function rowNotWritten(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: fputcsv() failed.');
        $failure->sinkName = $sinkName;

        return $failure;
    }

    public static function headerNotRead(string $sinkName): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . ' I/O failed: the header of the existing file cannot be read for append.');
        $failure->sinkName = $sinkName;

        return $failure;
    }
}
