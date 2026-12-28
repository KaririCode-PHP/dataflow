<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\DataFlow\Enum\ErrorKind;

/**
 * Every failure the DataFlow component throws: catch it to handle any of
 * them in one place, then branch on `$kind` instead of parsing messages.
 *
 * Each failure is a final class on the kariricode/exception base of its
 * kariricode/contract family, and belongs to one area: PipelineException,
 * StageException, SourceException or SinkException (ADR-018, ADR-021).
 * `$errorCode` is its DfCode case, `getCode()` the integer, and the message
 * starts with `[DF_51xx]`, so logs and dead-letter reasons stay greppable.
 *
 * Messages never carry record values (Spec V4.3.3 E-047): they name stages,
 * record indices, fields and codes; a wrapped foreign message is the
 * caller's own text, with control characters escaped. Every factory
 * declares an ErrorKind (Spec V4.3 §8.1).
 *
 * Preconditions: implemented only by the final failure classes of this
 * package, which are created through their named factories.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P5 (Continuous Observability): stable, machine-readable codes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\ErrorKind;
 * use KaririCode\DataFlow\Exception\DataFlowException;
 *
 * try {
 *     DataFlow::pipeline()->from(new ArraySource([]))->run();
 * } catch (DataFlowException $e) {
 *     $failure = $e;
 * }
 * assert(isset($failure) && $failure->kind === ErrorKind::Configuration);
 * ```
 *
 * References: Spec V4.3.3 §8.1, §8.4; ADR-018, ADR-021.
 *
 * @since 4.0.0
 *
 * @api
 */
interface DataFlowException extends ExceptionInterface
{
    /** Failure class per Spec V4.3 §8.1; branch on it instead of parsing messages. */
    public ErrorKind $kind { get; }
}
