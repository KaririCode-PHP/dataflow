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
 * ```php
 * use KaririCode\DataFlow\Core\PipelineResult;
 * use KaririCode\DataFlow\ValueObject\RecordCounts;
 * use KaririCode\DataFlow\ValueObject\RunOutcome;
 * use KaririCode\DataFlow\ValueObject\TraceId;
 *
 * $outcome = new RunOutcome(stoppedReason: 'limit of 2 records reached', resumedFromIndex: 499);
 *
 * $result = new PipelineResult(TraceId::generate(), new RecordCounts(), 0.5, $outcome);
 *
 * assert($result->wasStoppedEarly() && $result->wasResumed());
 * ```
 *
 * References: SPEC-001 §4 (value objects and settings).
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
