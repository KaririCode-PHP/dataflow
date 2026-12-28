<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Enum;

/**
 * Directive returned by a Stage to control pipeline flow.
 *
 * Preconditions: none.
 *
 * Thread-safety: pure enum; immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\LimitStage;
 * use KaririCode\DataFlow\Enum\StageOutcome;
 *
 * $stage = new LimitStage(1);
 * $record = new ImmutableRecord(0, ['id' => 1]);
 *
 * assert($stage->process($record)->outcome === StageOutcome::Continue);
 * assert($stage->process($record)->outcome === StageOutcome::Stop);
 * ```
 *
 * References: SPEC-001 §9 (stages); ADR-003.
 *
 * @since 4.0.0
 *
 * @api
 */
enum StageOutcome
{
    /** Pass the result record to the next stage. */
    case Continue;

    /** Drop this record silently; pipeline moves to the next source record. */
    case Skip;

    /**
     * Drop this record and stop consuming the source. Records admitted
     * earlier still run through the remaining stages, and buffering
     * stages are still finalized.
     */
    case Stop;

    /** Route the record to the dead-letter queue; pipeline continues. */
    case DeadLetter;
}
