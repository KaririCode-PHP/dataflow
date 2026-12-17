<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\Exception\RuntimeException;

/**
 * Pipeline failure of the Runtime family: an infrastructure or processing fault, which a RetryPolicy may repeat (HTTP edge: 500 or 503).
 *
 * Created only by its named factories below. Catch PipelineException for every
 * pipeline failure, or Contract\Exception\Runtime to handle the family at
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
 *    catch (Runtime $failure) { $edge->respond($failure); }
 *
 * References: kariricode/contract 2.11.0, namespace Exception (Spec V4.3.3
 * §8.4); kariricode/exception 2.0, the family bases; ADR-018, ADR-021.
 *
 * @since 5.1.0
 *
 * @api
 */
final class PipelineRuntimeException extends RuntimeException implements PipelineException
{
    private function __construct(DfCode $code, public readonly ErrorKind $kind, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function checkpointFailed(string $path, string $detail): self
    {
        return new self(code: DfCode::CheckpointFailed, kind: ErrorKind::Runtime, message: "Checkpoint '{$path}' could not be persisted: {$detail}");
    }

    public static function stageFailed(string $stageName, \Throwable $cause): self
    {
        return new self(code: DfCode::StageFailed, kind: ErrorKind::Runtime, message: "Stage '{$stageName}' failed: {$cause->getMessage()}", previous: $cause);
    }
}
