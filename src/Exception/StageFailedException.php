<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * A stage failure that halts the pipeline under the Fail policy.
 *
 * The run fails, so the class is a failure of the pipeline; the failure of
 * the stage is the previous exception, and the stage is `$stageName`.
 *
 * One final class per failure (Specification 4.8.1 §8.4, ADR-022): family
 * Runtime, kind Runtime, code 5110 (DfCode::StageFailed). It implements
 * PipelineException, so one catch takes every failure of the component.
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
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\ValidateStage;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\ErrorPolicy;
 * use KaririCode\DataFlow\Exception\StageFailedException;
 *
 * $pipeline = DataFlow::pipeline()
 *     ->from(new ArraySource([['id' => null]]))
 *     ->pipe(new ValidateStage(static fn(array $o): bool => isset($o['id']), ErrorPolicy::Fail))
 *     ->into(new NullSink());
 * try {
 *     $pipeline->run();
 * } catch (StageFailedException $e) {
 *     $halted = $e;
 * }
 * assert(isset($halted) && $halted->stageName === 'validate');
 * ```
 *
 * References: Spec V4.3.3 §8.4; KaririCode Specification 4.8.1 §8.4,
 * E-047, E-073, E-074; ADR-018, ADR-021, ADR-022.
 *
 * @since 8.0.0
 *
 * @api
 */
final class StageFailedException extends RuntimeException implements PipelineException
{
    /** How the failure classifies beside its family (Spec V4.3 §8.1). */
    public private(set) ErrorKind $kind = ErrorKind::Runtime;

    /** The stage that failed. */
    public private(set) string $stageName = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: DfCode::StageFailed, message: $message, previous: $previous);
    }

    public static function halted(string $stageName, \Throwable $cause): self
    {
        $failure = new self('Stage ' . self::quote($stageName) . ' failed.', $cause);
        $failure->stageName = $stageName;

        return $failure;
    }
}
