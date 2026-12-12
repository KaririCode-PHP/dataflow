<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

use KaririCode\DataFlow\Core\RunContext;

/**
 * A stage that needs the identity of the current run (trace id, pipeline name).
 *
 * The executor calls beginRun() on every RunAware stage before the first
 * record of each run; decorating bridges forward the call to their inner
 * stage. Used to stamp logs, events and metrics with the run's trace id.
 *
 * Preconditions: beginRun() is called before process() in every run.
 *
 * Thread-safety: implementations keep the context for the current run
 * only; one run at a time per instance.
 *
 * Side effects: beginRun() stores the context in the stage.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 *    public function beginRun(RunContext $run): void { $this->run = $run; }
 *
 * @since 5.0.0
 *
 * @api
 */
interface RunAware
{
    public function beginRun(RunContext $run): void;
}
