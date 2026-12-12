<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\ValueObject;

use KaririCode\DataFlow\Exception\PipelineConfigurationException;

/**
 * Record tallies of one run: consumed, emitted, skipped and dead-lettered.
 *
 * Preconditions: every count is >= 0.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 *    new RecordCounts(processed: 100, written: 97, skipped: 1, deadLettered: 2)
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class RecordCounts
{
    public function __construct(
        public int $processed = 0,
        public int $written = 0,
        public int $skipped = 0,
        public int $deadLettered = 0,
    ) {
        if (min($processed, $written, $skipped, $deadLettered) < 0) {
            throw PipelineConfigurationException::invalidConfiguration('result', 'record counts must be >= 0');
        }
    }
}
