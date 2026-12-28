<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Capability contract for stages that keep per-run state.
 *
 * LimitStage (counter), DeduplicateStage (seen set) and every
 * BufferingStage accumulate state while a run progresses. BatchPipeline
 * calls reset() on each StatefulStage before the first record of every
 * run, so a PipelineDefinition executed repeatedly — typical in
 * long-running workers — produces the same output on every run.
 *
 * Preconditions: reset() clears every piece of per-run state.
 *
 * Thread-safety: the executor calls reset() before every run; one run at a
 * time per instance.
 *
 * Side effects: reset() clears the stage's per-run state.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): state never leaks
 * between runs.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\LimitStage;
 *
 * $stage = new LimitStage(1);   // a StatefulStage
 * $stage->process(new ImmutableRecord(0, 'first'));
 * assert($stage->process(new ImmutableRecord(1, 'second'))->isTerminal());
 *
 * $stage->reset();   // the executor calls it when a run begins
 *
 * assert($stage->process(new ImmutableRecord(0, 'first'))->isContinue());
 * ```
 *
 * References: SPEC-001 §9 (stages); ADR-011.
 *
 * @since 4.2.0
 *
 * @api
 */
interface StatefulStage extends Stage
{
    /** Discard all state accumulated by previous runs. */
    public function reset(): void;
}
