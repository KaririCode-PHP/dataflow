<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * A run started while the same pipeline is running.
 *
 * run() is not re-entrant; the pipeline is `$pipeline`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Configuration, kind StateGuard, code 5103
 * (DfCode::PipelineAlreadyRunning). It implements PipelineException, so one
 * catch takes every failure of the component.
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
 * Example: a stage that calls run() of its own pipeline throws
 * named($name).
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class PipelineAlreadyRunningException extends ConfigurationException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::StateGuard;

    /** The pipeline that is running. */
    public private(set) string $pipeline = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::PipelineAlreadyRunning, message: $message, previous: $previous);
    }

    public static function named(string $pipeline): self
    {
        $failure = new self('Pipeline ' . self::quote($pipeline) . ' is already running; run() is not re-entrant.');
        $failure->pipeline = $pipeline;

        return $failure;
    }
}
