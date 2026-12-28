<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Contract\PipelineObserver;
use Psr\EventDispatcher\EventDispatcherInterface;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Event\PipelineCompleted;
use KaririCode\DataFlow\Event\PipelineFailed;
use KaririCode\DataFlow\Event\PipelineStarted;

/**
 * Emits PipelineStarted / PipelineCompleted / PipelineFailed via PSR-14.
 *
 * Registered with PipelineBuilder::observedBy(); the executor calls it
 * around every run, so lifecycle events no longer depend on manual calls.
 * The executor already isolates observer failures (fail-open).
 *
 * Preconditions: a PSR-14 EventDispatcherInterface.
 *
 * Thread-safety: stateless; the dispatcher decides its own thread-safety.
 *
 * Side effects: dispatches the lifecycle events through the dispatcher.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Integration\EventDispatcherObserver;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $dispatcher = new class implements EventDispatcherInterface {
 *     public array $names = [];
 *     public function dispatch(object $event): object
 *     {
 *         $this->names[] = new ReflectionClass($event)->getShortName();
 *         return $event;
 *     }
 * };
 * DataFlow::pipeline()->from(new ArraySource([1]))->into(new NullSink())
 *     ->observedBy(new EventDispatcherObserver($dispatcher))->run();
 *
 * assert($dispatcher->names === ['PipelineStarted', 'PipelineCompleted']);
 * ```
 *
 * References: PSR-14 Event Dispatcher.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 * @since 4.2.0
 *
 * @api
 */
final readonly class EventDispatcherObserver implements PipelineObserver
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
    ) {}

    #[\Override]
    public function onStart(RunContext $run): void
    {
        $this->dispatcher->dispatch(new PipelineStarted($run));
    }

    #[\Override]
    public function onComplete(RunContext $run, PipelineResult $result): void
    {
        $this->dispatcher->dispatch(new PipelineCompleted($run, $result));
    }

    #[\Override]
    public function onFailure(RunContext $run, \Throwable $error, int $lastProcessedIndex): void
    {
        $this->dispatcher->dispatch(new PipelineFailed(run: $run, exception: $error, lastProcessedIndex: $lastProcessedIndex));
    }
}
