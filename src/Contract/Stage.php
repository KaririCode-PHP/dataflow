<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

use KaririCode\DataFlow\Core\StageResult;

/**
 * A single processing unit within a pipeline.
 *
 * A Stage receives an immutable DataRecord, performs a domain operation,
 * and returns a StageResult that carries the (possibly transformed) record
 * and an outcome directive controlling pipeline flow.
 *
 * OUTCOME SEMANTICS
 * -----------------
 * - Continue    → pass the result record to the next stage
 * - Skip        → drop this record; counted in PipelineResult::$skippedCount
 * - DeadLetter  → route the record to the dead-letter queue; continue pipeline
 * - Stop        → drop this record and stop consuming the source; records
 *                 already admitted still run through the remaining stages
 *                 and buffering stages are still finalized
 *
 * Retries are not an outcome: a RetryPolicy configured on the pipeline
 * re-invokes process() when it throws a retryable exception.
 *
 * FAILURE SEMANTICS
 * -----------------
 * - StageException   → record-level failure routed by the pipeline ErrorPolicy
 * - PipelineException → halts the run regardless of ErrorPolicy
 * - any other Throwable → wrapped as StageException (DF_5111), then routed
 *
 * IMMUTABILITY CONTRACT
 * ---------------------
 * Stages MUST NOT mutate the incoming record. They MAY call
 * `$record->withPayload(...)` to produce a new instance.
 *
 * Preconditions: process() answers with a StageResult; a thrown exception
 * routes the record through the ErrorPolicy (DF_5111). With a RetryPolicy,
 * process() may run again for the same record.
 *
 * Thread-safety: called by one run at a time, never concurrently.
 *
 * Side effects: implementations should have none beyond per-run state, which
 * StatefulStage resets.
 *
 * ARFA 1.3 ALIGNMENT
 * ------------------
 * - P1 (Immutable State Transformation): input record is never mutated
 * - P2 (Reactive Flow Composition): stages are composable via PipelineBuilder
 *
 * Example:
 *
 *   new MapStage(fn($p) => [...$p, 'name' => strtoupper($p['name'])]);
 *
 * References: Railway Oriented Programming (Wlaschin).
 *
 * @see https://fsharpforfunandprofit.com/rop/
 * @since 4.0.0
 *
 * @api
 */
interface Stage
{
    /**
     * Process a record and return a stage result.
     *
     * @throws \KaririCode\DataFlow\Exception\StageException    record-level failure (policy applies)
     * @throws \KaririCode\DataFlow\Exception\PipelineException failure that must halt the run
     */
    public function process(DataRecord $record): StageResult;

    /**
     * Human-readable stage name for metrics, tracing and error messages.
     */
    public function name(): string;
}
