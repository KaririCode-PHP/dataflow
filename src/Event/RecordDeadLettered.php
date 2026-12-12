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
 *    $dispatcher->dispatch(new RecordDeadLettered($run, $record, $stage));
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
