<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Event;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\RunContext;

/**
 * Emitted when a decorated stage dead-letters a record.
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
 * use KaririCode\DataFlow\Core\Stage\ValidateStage;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Event\RecordDeadLettered;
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
 * $validate = new ValidateStage(static fn(array $order): bool|string => 'total is missing');
 * DataFlow::pipeline()->from(new ArraySource([['id' => 1]]))
 *     ->pipe(new EventDispatcherBridge($dispatcher, $validate))->into(new NullSink())->run();
 *
 * $event = $dispatcher->events[1];   // after StageExecuted
 * assert($event instanceof RecordDeadLettered && $event->reason() === 'total is missing');
 * ```
 *
 * References: PSR-14 Event Dispatcher.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 * @since 4.0.0
 *
 * @api
 */
final readonly class RecordDeadLettered
{
    public function __construct(
        public RunContext $run,
        public DataRecord $record,
        public string $stageName,
    ) {}

    public function reason(): string
    {
        return $this->record->deadLetterReason() ?? 'unknown';
    }
}
