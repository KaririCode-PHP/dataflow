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
 *    $dispatcher->dispatch(new PipelineFailed($run, $error, $lastIndex));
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
