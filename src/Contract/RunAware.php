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
 * ```php
 * use KaririCode\DataFlow\Contract\DataRecord;
 * use KaririCode\DataFlow\Contract\RunAware;
 * use KaririCode\DataFlow\Contract\Stage;
 * use KaririCode\DataFlow\Core\RunContext;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\StageResult;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $stage = new class implements Stage, RunAware {
 *     private string $pipeline = '';
 *     public function beginRun(RunContext $run): void { $this->pipeline = $run->pipelineName(); }
 *     public function process(DataRecord $record): StageResult
 *     {
 *         return StageResult::continue($record->withTag($this->pipeline));
 *     }
 *     public function name(): string { return 'origin-tag'; }
 * };
 * $sink = new ArraySink();
 * DataFlow::pipeline()->named('orders')->from(new ArraySource([1]))->pipe($stage)->into($sink)->run();
 *
 * assert($sink->records()[0]->tags() === ['orders']);
 * ```
 *
 * References: SPEC-001 §14 (observability); ADR-015.
 *
 * @since 5.0.0
 *
 * @api
 */
interface RunAware
{
    public function beginRun(RunContext $run): void;
}
