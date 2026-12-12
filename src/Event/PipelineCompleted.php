<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Event;

use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\RunContext;

/**
 * Emitted after a run finishes successfully, with its result.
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
 *    $dispatcher->dispatch(new PipelineCompleted($run, $result));
 *
 * References: PSR-14 Event Dispatcher.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 * @since 4.0.0
 *
 * @api
 */
final readonly class PipelineCompleted
{
    public function __construct(
        public RunContext $run,
        public PipelineResult $result,
    ) {}
}
