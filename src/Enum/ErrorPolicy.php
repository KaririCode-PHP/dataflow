<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Enum;

/**
 * Policy applied when a stage throws an exception.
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
 *    ->onError(ErrorPolicy::DeadLetter) // route bad records to DLQ
 *
 * References: Enterprise Integration Patterns, Dead Letter Channel.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/DeadLetterChannel.html
 * @since 4.0.0
 *
 * @api
 */
enum ErrorPolicy
{
    /**
     * Re-throw the exception; halt the pipeline immediately.
     * Use for: hard data-quality requirements.
     */
    case Fail;

    /**
     * Discard the record (counted in skippedCount); continue with the next one.
     * Use for: best-effort pipelines where partial output is acceptable.
     */
    case Skip;

    /**
     * Tag the record, push it to the dead-letter queue (and to a
     * DeadLetterRoutingSink, when configured), and continue.
     * Use for: pipelines that require manual review of failed records.
     */
    case DeadLetter;
}
