<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

/**
 * Record-level stage failures (DF_5111-DF_5119).
 *
 * A StageException is recoverable: the executor routes the affected record
 * according to the pipeline ErrorPolicy (Fail, Skip or DeadLetter). Any
 * other Throwable escaping a stage is wrapped by processingFailed() so the
 * policy applies uniformly to built-in and custom stages.
 *
 * Preconditions: implemented only by the final classes of this area, created
 * through their named factories (Spec V4.3 §8); messages never echo record
 * values (E-047).
 *
 * Its failures are final classes, one per kariricode/contract family, each on
 * the kariricode/exception base of that family (ADR-018, ADR-021); catch
 * this type for every stage failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\MapStage;
 * use KaririCode\DataFlow\Exception\StageException;
 * use KaririCode\DataFlow\Exception\StageProcessingFailedException;
 *
 * $stage = new MapStage(static fn(string $at): DateTimeImmutable => new DateTimeImmutable($at));
 * try {
 *     $stage->process(new ImmutableRecord(3, 'soon'));
 * } catch (StageException $e) {
 *     $failure = $e;
 * }
 * assert(isset($failure) && $failure instanceof StageProcessingFailedException);
 * ```
 *
 * References: Spec V4.3.3 §8.4; ADR-018, ADR-021.
 *
 * @since 4.0.0
 *
 * @api
 */
interface StageException extends DataFlowException {}
