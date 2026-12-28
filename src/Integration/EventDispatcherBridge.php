<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Contract\RunAware;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Event\RecordDeadLettered;
use KaririCode\DataFlow\Event\StageExecuted;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * PSR-14 stage-level events around a stage, each carrying the run context.
 *
 * Dispatches StageExecuted after every successful process() and, for a
 * DeadLetter outcome, RecordDeadLettered. Events need the RunContext, so
 * they are dispatched only inside a run (the executor calls beginRun()).
 * Inner exceptions propagate unchanged; dispatcher failures are swallowed
 * (fail-open). Lifecycle events come from EventDispatcherObserver.
 *
 * Preconditions: a PSR-14 EventDispatcherInterface;
 * buffering and expanding stages cannot be decorated (DF_5112).
 *
 * Thread-safety: keeps the current RunContext; one run at a time.
 *
 * Side effects: dispatches StageExecuted and RecordDeadLettered through the
 * dispatcher while a run is active.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\SelectStage;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Event\StageExecuted;
 * use KaririCode\DataFlow\Integration\EventDispatcherBridge;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $dispatcher = new class implements EventDispatcherInterface {
 *     public array $events = [];
 *     public function dispatch(object $event): object
 *     {
 *         return $this->events[] = $event;
 *     }
 * };
 * $stage = new EventDispatcherBridge($dispatcher, SelectStage::fields('id'));
 * DataFlow::pipeline()->from(new ArraySource([['id' => 1], ['id' => 2]]))->pipe($stage)
 *     ->into(new NullSink())->run();
 *
 * assert(count($dispatcher->events) === 2 && $dispatcher->events[0] instanceof StageExecuted);
 * ```
 *
 * References: PSR-14 Event Dispatcher.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 * @since 4.0.0
 *
 * @api
 */
final class EventDispatcherBridge implements StatefulStage, RunAware
{
    private ?RunContext $run = null;

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly Stage $inner,
    ) {
        if ($inner instanceof BufferingStage || $inner instanceof ExpandingStage) {
            throw StageConfigurationException::undecoratable('event-dispatcher', $inner->name());
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $start   = hrtime(true);
        $result  = $this->inner->process($record);
        $elapsed = intdiv(hrtime(true) - $start, 1_000);
        $run     = $this->run;

        if ($run === null) {
            return $result;
        }

        $this->dispatch(new StageExecuted(run: $run, stageName: $this->inner->name(), result: $result, elapsedMicroseconds: $elapsed));

        if ($result->outcome === StageOutcome::DeadLetter) {
            $this->dispatch(new RecordDeadLettered(run: $run, record: $result->record, stageName: $this->inner->name()));
        }

        return $result;
    }

    #[\Override]
    public function beginRun(RunContext $run): void
    {
        $this->run = $run;

        if ($this->inner instanceof RunAware) {
            $this->inner->beginRun($run);
        }
    }

    #[\Override]
    public function reset(): void
    {
        if ($this->inner instanceof StatefulStage) {
            $this->inner->reset();
        }
    }

    #[\Override]
    public function name(): string
    {
        return $this->inner->name();
    }

    private function dispatch(object $event): void
    {
        try {
            $this->dispatcher->dispatch($event);
        } catch (\Throwable) {
            // Fail-open: dispatcher failures never interrupt the pipeline.
        }
    }
}
