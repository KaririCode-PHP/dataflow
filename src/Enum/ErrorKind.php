<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Enum;

/**
 * Failure class of a DataFlow exception, following the KaririCode Spec V4.3 §8.1 taxonomy.
 *
 * Callers branch on the class of a failure without parsing messages:
 * Configuration (fix the setup), StateGuard (a caller broke a precondition
 * that a canX() query exposes), NotFound (a required resource is absent),
 * Validation (a record or value is invalid), Protocol (a remote peer
 * violated its protocol) and Runtime (I/O or processing fault, the only
 * class worth retrying).
 *
 * Preconditions: none.
 *
 * Thread-safety: pure enum; immutable.
 *
 * Side effects: none.
 *
 * Every exception also implements one kariricode/contract family, which the
 * kind refines: StateGuard and Configuration map to the Configuration family,
 * so retry policies never repeat them; Runtime maps to Runtime (ADR-018,
 * ADR-019).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\ErrorKind;
 * use KaririCode\DataFlow\Exception\DataFlowException;
 *
 * try {
 *     DataFlow::pipeline()->withBatchSize(0);
 * } catch (DataFlowException $e) {
 *     $kind = $e->kind;
 * }
 * // only a Runtime failure is worth trying again
 * assert(isset($kind) && $kind === ErrorKind::Configuration);
 * ```
 *
 * References: KaririCode Spec V4.3.3 §8.1 (failure taxonomy).
 *
 * @since 5.0.0
 *
 * @api
 */
enum ErrorKind
{
    case Configuration;
    case StateGuard;
    case NotFound;
    case Validation;
    case Protocol;
    case Runtime;
}
