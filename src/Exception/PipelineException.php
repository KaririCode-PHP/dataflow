<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

/**
 * Pipeline configuration, lifecycle and halting failures (DF_5100-DF_5110).
 *
 * A PipelineException thrown from inside a stage is never subject to the
 * pipeline ErrorPolicy: it always halts the run. Stages use
 * stageFailed() to express "this failure is fatal regardless of policy".
 *
 * Preconditions: implemented only by the final classes of this area, created
 * through their named factories (Spec V4.3 §8); messages never echo record
 * values (E-047).
 *
 * Its failures are final classes, one per kariricode/contract family, each on
 * the kariricode/exception base of that family (ADR-018, ADR-021); catch
 * this type for every pipeline failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Exception\MissingSinkException;
 * use KaririCode\DataFlow\Exception\PipelineException;
 *
 * try {
 *     DataFlow::pipeline()->from(new ArraySource([]))->build();
 * } catch (PipelineException $e) {
 *     $failure = $e;
 * }
 * assert(isset($failure) && $failure instanceof MissingSinkException);
 * ```
 *
 * References: Spec V4.3.3 §8.4; ADR-018, ADR-021.
 *
 * @since 4.0.0
 *
 * @api
 */
interface PipelineException extends DataFlowException {}
