<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\ConfigurationException;

/**
 * Pipeline failure of the Configuration family: misconfiguration, or API misuse caught by a state guard; never worth retrying (HTTP edge: 500).
 *
 * Created only by its named factories below. Catch PipelineException for every
 * pipeline failure, or Contract\Exception\Configuration to handle the family at
 * an edge regardless of the component that threw it.
 *
 * Preconditions: created only through its named factories.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): the family, not the transport,
 * classifies the failure.
 *
 * Example:
 *
 *    catch (Configuration $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3
 * §8.4); kariricode/exception 2.0, the family bases; ADR-018, ADR-021.
 *
 * @since 5.1.0
 *
 * @api
 */
final class PipelineConfigurationException extends ConfigurationException implements PipelineException
{
    private function __construct(DfCode $code, public readonly ErrorKind $kind, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function missingSource(string $name): self
    {
        return new self(code: DfCode::PipelineMissingSource, kind: ErrorKind::Configuration, message: "Pipeline '{$name}' has no source configured.");
    }

    public static function missingSink(string $name): self
    {
        return new self(code: DfCode::PipelineMissingSink, kind: ErrorKind::Configuration, message: "Pipeline '{$name}' has no sink configured.");
    }

    public static function invalidBatchSize(int $size): self
    {
        return new self(code: DfCode::InvalidBatchSize, kind: ErrorKind::Configuration, message: "Batch size must be >= 1; got {$size}.");
    }

    public static function alreadyRunning(string $name): self
    {
        return new self(
            code: DfCode::PipelineAlreadyRunning,
            kind: ErrorKind::StateGuard,
            message: "Pipeline '{$name}' is already running; run() is not re-entrant.",
        );
    }

    public static function invalidConfiguration(string $name, string $detail): self
    {
        return new self(code: DfCode::PipelineMisconfigured, kind: ErrorKind::Configuration, message: "Pipeline '{$name}' misconfigured: {$detail}");
    }
}
