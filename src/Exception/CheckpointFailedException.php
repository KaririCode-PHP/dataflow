<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A checkpoint that could not be written or renamed into place.
 *
 * The file is `$path`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5105 (DfCode::CheckpointFailed). It
 * implements PipelineException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\Core\Resilience\Checkpoint;
 * use KaririCode\DataFlow\Exception\CheckpointFailedException;
 *
 * $checkpoint = new Checkpoint('daily-import', '/no/such/directory');
 * try {
 *     $checkpoint->save(499);
 * } catch (CheckpointFailedException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->path === '/no/such/directory/daily-import.checkpoint.json');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class CheckpointFailedException extends RuntimeException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The checkpoint file. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::CheckpointFailed, message: $message, previous: $previous);
    }

    public static function notPersisted(string $path): self
    {
        $failure = new self('Checkpoint ' . self::quote($path) . ' could not be persisted: the write or the rename failed.');
        $failure->path = $path;

        return $failure;
    }
}
