<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A batch size below 1.
 *
 * The message states the bound and never repeats the size; the size is
 * `$size` (E-047).
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind Configuration, code 5102 (DfCode::InvalidBatchSize).
 * It implements PipelineException, so one catch takes every failure of the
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
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Exception\InvalidBatchSizeException;
 *
 * try {
 *     DataFlow::pipeline()->withBatchSize(0);
 * } catch (InvalidBatchSizeException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->size === 0);
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class InvalidBatchSizeException extends ConfigurationException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Configuration;

    /** The batch size that was refused. */
    public private(set) int $size = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::InvalidBatchSize, message: $message, previous: $previous);
    }

    public static function belowOne(int $size): self
    {
        $failure = new self('The batch size must be at least 1.');
        $failure->size = $size;

        return $failure;
    }
}
