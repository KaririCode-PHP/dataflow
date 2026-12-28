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
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\TapStage;
 * use KaririCode\DataFlow\Exception\PipelineAlreadyRunningException;
 *
 * $pipeline = null;
 * $reenter = new TapStage(static function () use (&$pipeline): void {
 *     $pipeline->run();
 * });
 * $definition = new PipelineDefinition(new ArraySource([1]), [$reenter], new NullSink());
 * $pipeline = new BatchPipeline($definition);
 * try {
 *     $pipeline->run();
 * } catch (PipelineAlreadyRunningException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused) && $refused->pipeline === 'unnamed');
 * ```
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
