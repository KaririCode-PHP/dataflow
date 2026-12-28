<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ValidationException;

/**
 * A record a sink cannot write: its payload breaks a rule of the format or
 * of the routes.
 *
 * Each named constructor states one rule; the sink is `$sinkName` and the
 * record `$recordIndex`. The fields of the record stay out of the message
 * (E-047); a dependency's message stays in the previous exception.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Validation, kind Validation, code 5135 (DfCode::SinkRecordRejected). It
 * implements SinkException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Sink\BranchSink;
 * use KaririCode\DataFlow\Exception\UnwritableRecordException;
 *
 * $sink = BranchSink::pairs([[static fn(): bool => false, new ArraySink()]]);
 * try {
 *     $sink->write(new ImmutableRecord(12, ['country' => 'BR']));
 * } catch (UnwritableRecordException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->sinkName === 'branch' && $refused->recordIndex === 12);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class UnwritableRecordException extends ValidationException implements SinkException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Validation;

    /** The sink that refused the record. */
    public private(set) string $sinkName = '';

    /** The index of the record. */
    public private(set) int $recordIndex = 0;

    /** The type of the payload, for payloadNotAnArray(). */
    public private(set) ?string $payloadType = null;

    /**
     * The fields of the record the rule names.
     *
     * @var list<string>
     */
    public private(set) array $fields = [];

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::SinkRecordRejected, message: $message, previous: $previous);
    }

    public static function noRouteMatched(string $sinkName, int $recordIndex): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . " cannot write record #{$recordIndex}: no branch predicate matched and no fallback route is configured.");
        $failure->sinkName = $sinkName;
        $failure->recordIndex = $recordIndex;

        return $failure;
    }

    public static function payloadNotAnArray(string $sinkName, int $recordIndex, mixed $payload): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . " cannot write record #{$recordIndex}: the payload must be an array.");
        $failure->sinkName = $sinkName;
        $failure->recordIndex = $recordIndex;
        $failure->payloadType = get_debug_type($payload);

        return $failure;
    }

    /**
     * @param list<string> $fields
     */
    public static function fieldsNotInHeader(string $sinkName, int $recordIndex, array $fields): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . " cannot write record #{$recordIndex}: the record has fields that are not in the CSV header.");
        $failure->sinkName = $sinkName;
        $failure->recordIndex = $recordIndex;
        $failure->fields = $fields;

        return $failure;
    }

    public static function fieldNotWritable(string $sinkName, int $recordIndex, string $field, ?\Throwable $previous = null): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . " cannot write record #{$recordIndex}: a field cannot be written as text.", $previous);
        $failure->sinkName = $sinkName;
        $failure->recordIndex = $recordIndex;
        $failure->fields = [$field];

        return $failure;
    }

    public static function notJsonEncodable(string $sinkName, int $recordIndex, ?\Throwable $previous = null): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . " cannot write record #{$recordIndex}: the record is not JSON-encodable.", $previous);
        $failure->sinkName = $sinkName;
        $failure->recordIndex = $recordIndex;

        return $failure;
    }

    public static function notXmlWritable(string $sinkName, int $recordIndex, ?\Throwable $previous = null): self
    {
        $failure = new self('Sink ' . self::quote($sinkName) . " cannot write record #{$recordIndex}: the record cannot be written as XML.", $previous);
        $failure->sinkName = $sinkName;
        $failure->recordIndex = $recordIndex;

        return $failure;
    }
}
