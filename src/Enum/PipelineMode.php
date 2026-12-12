<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Enum;

/**
 * Execution mode for a pipeline run.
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
 *    ->inMode(PipelineMode::Stream) // flush after every record
 *
 * @since 4.0.0
 *
 * @api
 */
enum PipelineMode
{
    /**
     * Stream records; flush the sink every batchSize records.
     * Best for: bulk ETL where throughput matters more than latency.
     */
    case Batch;

    /**
     * Stream records; flush the sink after every record.
     * Best for: lowest latency / tailing consumers; highest I/O cost.
     */
    case Stream;

    /**
     * Stream records; flush every batchSize records OR when flushIntervalMs
     * elapsed since the last flush, whichever comes first (Kafka
     * batch.size + linger.ms style trigger).
     * Best for: slow or bursty sources (HTTP, generators) needing bounded latency.
     */
    case MicroBatch;
}
