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
 * ```php
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\MapStage;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\ErrorPolicy;
 *
 * $parse = new MapStage(static fn(string $at): DateTimeImmutable => new DateTimeImmutable($at));
 *
 * $result = DataFlow::pipeline()
 *     ->from(new ArraySource(['2026-03-01', 'soon']))
 *     ->pipe($parse)
 *     ->into(new NullSink())
 *     ->onError(ErrorPolicy::Skip)
 *     ->run();
 *
 * assert($result->writtenCount === 1 && $result->skippedCount === 1);
 * ```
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
