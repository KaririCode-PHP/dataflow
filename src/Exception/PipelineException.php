<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;

/**
 * Pipeline configuration, lifecycle and halting failures (DF_5100-DF_5110).
 *
 * A PipelineException thrown from inside a stage is never subject to the
 * pipeline ErrorPolicy: it always halts the run. Stages use
 * stageFailed() to express "this failure is fatal regardless of policy".
 *
 * Preconditions: Created only through the named factories (Spec V4.3 §8);
 * messages never echo record values (E-047).
 *
 * Concrete instances are final subclasses, one per kariricode/contract
 * exception family (ADR-018); catch this class for every pipeline failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P5 (Continuous Observability).
 *
 * Example:
 *
 *    throw PipelineException::missingSource($name);
 *
 * @since 4.0.0
 */
abstract class PipelineException extends DataFlowException
{
    public const int MISSING_SOURCE        = 5100;
    public const int MISSING_SINK          = 5101;
    public const int INVALID_BATCH_SIZE    = 5102;
    public const int ALREADY_RUNNING       = 5103;
    public const int INVALID_CONFIGURATION = 5104;
    public const int CHECKPOINT_FAILED     = 5105;
    public const int RECORD_REJECTED       = 5106;
    public const int STAGE_FAILED          = 5110;

    public static function missingSource(string $name): self
    {
        return PipelineConfigurationException::make(self::MISSING_SOURCE, ErrorKind::Configuration, "Pipeline '{$name}' has no source configured.");
    }

    public static function missingSink(string $name): self
    {
        return PipelineConfigurationException::make(self::MISSING_SINK, ErrorKind::Configuration, "Pipeline '{$name}' has no sink configured.");
    }

    public static function invalidBatchSize(int $size): self
    {
        return PipelineConfigurationException::make(self::INVALID_BATCH_SIZE, ErrorKind::Configuration, "Batch size must be >= 1; got {$size}.");
    }

    public static function alreadyRunning(string $name): self
    {
        return PipelineConfigurationException::make(self::ALREADY_RUNNING, ErrorKind::StateGuard, "Pipeline '{$name}' is already running; run() is not re-entrant.");
    }

    public static function invalidConfiguration(string $name, string $detail): self
    {
        return PipelineConfigurationException::make(self::INVALID_CONFIGURATION, ErrorKind::Configuration, "Pipeline '{$name}' misconfigured: {$detail}");
    }

    public static function checkpointFailed(string $path, string $detail): self
    {
        return PipelineRuntimeException::make(self::CHECKPOINT_FAILED, ErrorKind::Runtime, "Checkpoint '{$path}' could not be persisted: {$detail}");
    }

    public static function recordRejected(string $origin, int $recordIndex, string $reason): self
    {
        return PipelineValidationException::make(self::RECORD_REJECTED, ErrorKind::Validation, "Record #{$recordIndex} rejected by {$origin}: {$reason}");
    }

    public static function stageFailed(string $stageName, \Throwable $cause): self
    {
        return PipelineRuntimeException::make(self::STAGE_FAILED, ErrorKind::Runtime, "Stage '{$stageName}' failed: {$cause->getMessage()}", $cause);
    }
}
