<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

/**
 * Sink emission failures (DF_5130-DF_5139).
 *
 * Sinks MUST NOT drop data silently: any record or field that cannot be
 * represented in the destination format raises a SinkException, which
 * aborts the run.
 *
 * Preconditions: implemented only by the final classes of this area, created
 * through their named factories (Spec V4.3 §8); messages never echo record
 * values (E-047).
 *
 * Its failures are final classes, one per kariricode/contract family, each on
 * the kariricode/exception base of that family (ADR-018, ADR-021); catch
 * this type for every sink failure.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Sink\JsonSink;
 * use KaririCode\DataFlow\Exception\SinkException;
 * use KaririCode\DataFlow\Exception\SinkNotOpenException;
 *
 * try {
 *     new JsonSink('events.jsonl')->write(new ImmutableRecord(0, ['id' => 1]));
 * } catch (SinkException $e) {
 *     $failure = $e;
 * }
 * assert(isset($failure) && $failure instanceof SinkNotOpenException);
 * ```
 *
 * References: Spec V4.3.3 §8.4; ADR-018, ADR-021.
 *
 * @since 4.0.0
 *
 * @api
 */
interface SinkException extends DataFlowException {}
