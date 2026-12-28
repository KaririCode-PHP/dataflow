<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ValidationException;

/**
 * A record a stage refuses: its payload, or what a collaborator made of it,
 * breaks a rule of the stage.
 *
 * Each named constructor states one rule; the stage is `$stageName` and the
 * record `$recordIndex`. What a validator reported is `$violations`, never
 * part of the message (E-047); a dead-letter reason carries it.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Validation, kind Validation, code 5113 (DfCode::RecordInvalid). It
 * implements StageException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\Core\Stage\RenameStage;
 * use KaririCode\DataFlow\Exception\InvalidRecordException;
 *
 * $stage = RenameStage::map(['mail' => 'email']);
 * try {
 *     $stage->process(new ImmutableRecord(4, ['mail' => 'a@example.com', 'email' => 'b@example.com']));
 * } catch (InvalidRecordException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->recordIndex === 4 && $refused->field === 'email');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class InvalidRecordException extends ValidationException implements StageException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Validation;

    /** The stage that refused the record. */
    public private(set) string $stageName = '';

    /** The index of the record. */
    public private(set) int $recordIndex = 0;

    /** The type of the payload, or of what the collaborator returned, when the rule is about it. */
    public private(set) ?string $payloadType = null;

    /** The field the rule concerns, for renameWouldOverwrite(). */
    public private(set) ?string $field = null;

    /**
     * What a validator reported, one entry per field.
     *
     * @var list<string>
     */
    public private(set) array $violations = [];

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::RecordInvalid, message: $message, previous: $previous);
    }

    public static function expansionNotRecords(string $stageName, int $recordIndex): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: expand() must return DataRecord instances.");
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;

        return $failure;
    }

    public static function expanderNotIterable(string $stageName, int $recordIndex, mixed $payloads): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: the expander must return an iterable.");
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;
        $failure->payloadType = get_debug_type($payloads);

        return $failure;
    }

    public static function payloadNotAnArray(string $stageName, int $recordIndex, mixed $payload): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: the payload must be an array.");
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;
        $failure->payloadType = get_debug_type($payload);

        return $failure;
    }

    public static function payloadNotAnObject(string $stageName, int $recordIndex, mixed $payload): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: the payload must be an object.");
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;
        $failure->payloadType = get_debug_type($payload);

        return $failure;
    }

    public static function mapperNeedsAnObject(string $stageName, int $recordIndex, mixed $payload): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: map() takes an object payload; hydrate rows with ObjectNormalizerBridge::hydrate() first.");
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;
        $failure->payloadType = get_debug_type($payload);

        return $failure;
    }

    public static function renameWouldOverwrite(string $stageName, int $recordIndex, string $field): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: renaming would overwrite the field " . self::quote($field) . '.');
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;
        $failure->field = $field;

        return $failure;
    }

    /**
     * @param list<string> $violations
     */
    public static function violations(string $stageName, int $recordIndex, array $violations): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " rejected record #{$recordIndex}: the record breaks the rules of the validator.");
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;
        $failure->violations = $violations;

        return $failure;
    }
}
