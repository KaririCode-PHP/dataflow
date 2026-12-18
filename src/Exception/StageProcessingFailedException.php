<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A stage that failed while it processed a record.
 *
 * The failure is the previous exception; the stage is `$stageName` and the
 * record `$recordIndex`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5111 (DfCode::StageProcessingFailed). It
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
 * Example: a transform callable that throws on record 3 is reported as
 * onRecord('transform', 3, $e).
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class StageProcessingFailedException extends RuntimeException implements StageException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The stage that failed. */
    public private(set) string $stageName = '';

    /** The index of the record. */
    public private(set) int $recordIndex = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::StageProcessingFailed, message: $message, previous: $previous);
    }

    public static function onRecord(string $stageName, int $recordIndex, \Throwable $cause): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . " failed on record #{$recordIndex}.", $cause);
        $failure->stageName = $stageName;
        $failure->recordIndex = $recordIndex;

        return $failure;
    }
}
