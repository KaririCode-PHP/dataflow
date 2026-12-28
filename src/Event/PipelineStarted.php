<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Event;

use KaririCode\DataFlow\Core\RunContext;

/**
 * Emitted before a run opens its source.
 *
 * Carries the RunContext, so listeners correlate it with every other
 * signal of the run through the W3C trace id.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Event\PipelineStarted;
 * use KaririCode\DataFlow\Integration\EventDispatcherObserver;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $dispatcher = new class implements EventDispatcherInterface {
 *     public array $events = [];
 *     public function dispatch(object $event): object
 *     {
 *         return $this->events[] = $event;
 *     }
 * };
 * DataFlow::pipeline()->named('orders')->from(new ArraySource([]))->into(new NullSink())
 *     ->observedBy(new EventDispatcherObserver($dispatcher))->run();
 *
 * $started = $dispatcher->events[0];
 * assert($started instanceof PipelineStarted && $started->run->pipelineName() === 'orders');
 * ```
 *
 * References: PSR-14 Event Dispatcher.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 * @since 4.0.0
 *
 * @api
 */
final readonly class PipelineStarted
{
    public \DateTimeImmutable $occurredAt;

    public function __construct(
        public RunContext $run,
    ) {
        $this->occurredAt = new \DateTimeImmutable();
    }
}
