<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\ValueObject;

use KaririCode\DataFlow\Contract\DataRecord;

/**
 * How a run ended: retained dead letters, stop reason and resume point.
 *
 * Preconditions: $resumedFromIndex is -1 when the run did not resume.
 *
 * Thread-safety: immutable (records are immutable values).
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 *    new RunOutcome($queue->all(), stoppedReason: 'limit reached')
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class RunOutcome
{
    /** @param list<DataRecord> $deadLetterRecords */
    public function __construct(
        public array $deadLetterRecords = [],
        public ?string $stoppedReason = null,
        public int $resumedFromIndex = -1,
    ) {}
}
