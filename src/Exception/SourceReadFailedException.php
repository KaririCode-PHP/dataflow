<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A source that could not read its input: a file, a request, a document or
 * its turn at a rate limiter.
 *
 * Each named constructor states one rule; the source is `$sourceName`. A
 * dependency's message stays in the previous exception and out of this one
 * (E-047); a position, a cURL error number or a wait is typed data.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5121 (DfCode::SourceReadError). It implements
 * SourceException, so one catch takes every failure of the component.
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
 * use KaririCode\DataFlow\Exception\SourceReadFailedException;
 *
 * $file = sys_get_temp_dir() . '/read-object.json';
 * file_put_contents($file, '{"id":1}');
 * try {
 *     new JsonSource($file, arrayMode: true)->cursor();
 * } catch (SourceReadFailedException $e) {
 *     $refused = $e;
 * }
 * unlink($file);
 * assert(isset($refused) && $refused->documentType === 'array');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class SourceReadFailedException extends RuntimeException implements SourceException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The source that could not read. */
    public private(set) string $sourceName = '';

    /** The row or the line where reading failed. */
    public private(set) ?int $position = null;

    /**
     * The header columns that repeat, for duplicateHeader().
     *
     * @var list<string>
     */
    public private(set) array $columns = [];

    /** The type of the root of the JSON document, for notAnArray(). */
    public private(set) ?string $documentType = null;

    /** The cURL error number, for curlFailed(). */
    public private(set) ?int $curlError = null;

    /** How long the source waited for the rate limiter, for rateLimitExceeded(). */
    public private(set) ?int $waitedSeconds = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SourceReadError, message: $message, previous: $previous);
    }

    public static function fromCause(string $sourceName, \Throwable $cause): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: the reader failed.', $cause);
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function fileNotReadable(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: the file is not readable.');
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function fileNotOpened(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: the file cannot be opened.');
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function afterRow(string $sourceName, int $row): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " read error: reading failed after row {$row}.");
        $failure->sourceName = $sourceName;
        $failure->position = $row;

        return $failure;
    }

    public static function afterLine(string $sourceName, int $line): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " read error: reading failed after line {$line}.");
        $failure->sourceName = $sourceName;
        $failure->position = $line;

        return $failure;
    }

    /**
     * @param list<string> $columns
     */
    public static function duplicateHeader(string $sourceName, array $columns): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: the header repeats a column.');
        $failure->sourceName = $sourceName;
        $failure->columns = $columns;

        return $failure;
    }

    public static function notAnArray(string $sourceName, mixed $document): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: arrayMode requires a JSON array at the root.');
        $failure->sourceName = $sourceName;
        $failure->documentType = get_debug_type($document);

        return $failure;
    }

    public static function xmlNotOpened(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: XMLReader could not open the file.');
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function malformedXml(string $sourceName, int $line): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " read error: the XML is not well formed at line {$line}.");
        $failure->sourceName = $sourceName;
        $failure->position = $line;

        return $failure;
    }

    public static function xmlElementNotExpanded(string $sourceName, ?int $line = null): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: an element could not be expanded.');
        $failure->sourceName = $sourceName;
        $failure->position = $line;

        return $failure;
    }

    public static function curlNotInitialised(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: cURL could not be initialised.');
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function curlFailed(string $sourceName, int $curlError): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " read error: the cURL transfer failed with error {$curlError}.");
        $failure->sourceName = $sourceName;
        $failure->curlError = $curlError;

        return $failure;
    }

    public static function requestFailed(string $sourceName): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . ' read error: the request failed.');
        $failure->sourceName = $sourceName;

        return $failure;
    }

    public static function rateLimitExceeded(string $sourceName, int $waitedSeconds): self
    {
        $failure = new self('Source ' . self::quote($sourceName) . " read error: the rate limit held after a wait of {$waitedSeconds} s.");
        $failure->sourceName = $sourceName;
        $failure->waitedSeconds = $waitedSeconds;

        return $failure;
    }
}
