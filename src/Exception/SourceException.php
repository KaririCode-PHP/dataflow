<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

/**
 * Source ingestion failures (DF_5120-DF_5129).
 *
 * Source failures are not record-level: they abort the run. Malformed
 * individual records are instead emitted as dead-lettered "poison"
 * records and routed by the pipeline ErrorPolicy.
 *
 * Preconditions: implemented only by the final classes of this area, created
 * through their named factories (Spec V4.3 §8); messages never echo record
 * values (E-047).
 *
 * Its failures are final classes, one per kariricode/contract family, each on
 * the kariricode/exception base of that family (ADR-018, ADR-021); catch
 * this type for every source failure.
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
 * use KaririCode\DataFlow\Core\Source\CsvSource;
 * use KaririCode\DataFlow\Exception\SourceException;
 * use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
 *
 * try {
 *     new CsvSource('/no/such/users.csv')->open();
 * } catch (SourceException $e) {
 *     $failure = $e;
 * }
 * assert(isset($failure) && $failure instanceof SourceFileNotFoundException);
 * ```
 *
 * References: Spec V4.3.3 §8.4; ADR-018, ADR-021.
 *
 * @since 4.0.0
 *
 * @api
 */
interface SourceException extends DataFlowException {}
