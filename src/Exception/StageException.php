<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;

/**
 * Record-level stage failures (DF_5111-DF_5119).
 *
 * A StageException is recoverable: the executor routes the affected record
 * according to the pipeline ErrorPolicy (Fail, Skip or DeadLetter). Any
 * other Throwable escaping a stage is wrapped by processingFailed() so the
 * policy applies uniformly to built-in and custom stages.
 *
 * Preconditions: Created only through the named factories (Spec V4.3 §8);
 * messages never echo record values (E-047).
 *
 * Concrete instances are final subclasses, one per kariricode/contract
 * exception family (ADR-018); catch this class for every stage failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition).
 *
 * Example:
 *
 *    throw StageException::recordInvalid($this->name(), $record->index(), 'amount must be positive');
 *
 * @since 4.0.0
 */
abstract class StageException extends DataFlowException
{
    public const int PROCESSING_FAILED     = 5111;
    public const int INVALID_CONFIGURATION = 5112;

    public static function processingFailed(string $stageName, int $recordIndex, \Throwable $cause): self
    {
        return StageRuntimeException::make(
            self::PROCESSING_FAILED,
            ErrorKind::Runtime,
            "Stage '{$stageName}' failed on record #{$recordIndex}: {$cause->getMessage()}",
            $cause,
        );
    }

    public static function recordInvalid(string $stageName, int $recordIndex, string $reason): self
    {
        return StageValidationException::make(self::PROCESSING_FAILED, ErrorKind::Validation, "Stage '{$stageName}' rejected record #{$recordIndex}: {$reason}");
    }

    public static function undecoratable(string $decorator, string $innerName): self
    {
        return StageConfigurationException::make(
            self::INVALID_CONFIGURATION,
            ErrorKind::Configuration,
            "Stage '{$decorator}' cannot decorate '{$innerName}': buffering and expanding stages lose "
            . 'their capability behind a decorator and would drop records',
        );
    }

    public static function invalidConfiguration(string $stageName, string $detail): self
    {
        return StageConfigurationException::make(self::INVALID_CONFIGURATION, ErrorKind::Configuration, "Stage '{$stageName}' misconfigured: {$detail}");
    }
}
