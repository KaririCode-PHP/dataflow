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
 *    $limit = new LimitStage(100);   // reset() by the executor per run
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
