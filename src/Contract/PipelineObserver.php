<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\PipelineResult;

/**
 * Lifecycle hook invoked by the executor around every run.
 *
 * Observers are fail-open: an exception thrown by an observer is
 * swallowed so that observability can never change the outcome of a run
 * (ARFA 1.3 P5 must not compromise P2). EventDispatcherObserver adapts
 * these hooks to PSR-14 lifecycle events.
 *
 * Preconditions: implementations should not throw; the executor swallows
 * observer exceptions, so observability never changes a run's outcome (fail-
 * open).
 *
 * Thread-safety: called synchronously by the run that owns it; exceptions are
 * swallowed (fail-open), so an observer never changes the outcome.
 *
 * Side effects: implementations typically write logs, events or metrics; the
 * executor swallows their exceptions.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Contract\PipelineObserver;
 * use KaririCode\DataFlow\Core\PipelineResult;
 * use KaririCode\DataFlow\Core\RunContext;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $audit = new class implements PipelineObserver {
 *     public array $events = [];
 *     public function onStart(RunContext $run): void { $this->events[] = 'start'; }
 *     public function onComplete(RunContext $run, PipelineResult $result): void
 *     {
 *         $this->events[] = "done:{$result->writtenCount}";
 *     }
 *     public function onFailure(RunContext $run, Throwable $error, int $lastProcessedIndex): void {}
 * };
 * DataFlow::pipeline()->from(new ArraySource([1, 2]))->into(new NullSink())
 *     ->observedBy($audit)->run();
 *
 * assert($audit->events === ['start', 'done:2']);
 * ```
 *
 * References: SPEC-001 §14 (observability); ADR-011.
 *
 * @since 4.2.0
 *
 * @api
 */
interface PipelineObserver
{
    /** Called before the source is opened. */
    public function onStart(RunContext $run): void;

    /** Called after a successful run, with its result. */
    public function onComplete(RunContext $run, PipelineResult $result): void;

    /** Called when the run aborts; $lastProcessedIndex is -1 when no record was consumed. */
    public function onFailure(RunContext $run, \Throwable $error, int $lastProcessedIndex): void;
}
