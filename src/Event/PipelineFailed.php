<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Event;

use KaririCode\DataFlow\Core\RunContext;

/**
 * Emitted when a run aborts; $lastProcessedIndex is -1 when no record was consumed.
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
 * use KaririCode\DataFlow\Core\Source\JsonSource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Event\PipelineFailed;
 * use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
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
 * try {
 *     DataFlow::pipeline()->from(new JsonSource('/no/such/orders.jsonl'))->into(new NullSink())
 *         ->observedBy(new EventDispatcherObserver($dispatcher))->run();
 * } catch (SourceFileNotFoundException) {
 * }
 * $failed = $dispatcher->events[1];
 * assert($failed instanceof PipelineFailed && $failed->lastProcessedIndex === -1);
 * ```
 *
 * References: PSR-14 Event Dispatcher.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 * @since 4.0.0
 *
 * @api
 */
final readonly class PipelineFailed
{
    public function __construct(
        public RunContext $run,
        public \Throwable $exception,
        public int $lastProcessedIndex,
    ) {}
}
