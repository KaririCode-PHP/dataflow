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
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\TapStage;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\PipelineMode;
 *
 * $sink = new ArraySink();
 * $written = [];
 *
 * DataFlow::pipeline()
 *     ->from(new ArraySource([1, 2]))
 *     ->pipe(new TapStage(static function () use ($sink, &$written): void {
 *         $written[] = $sink->writtenCount();
 *     }))
 *     ->into($sink)
 *     ->inMode(PipelineMode::Stream)   // flushes after every record
 *     ->run();
 *
 * assert($written === [0, 1]);
 * ```
 *
 * References: SPEC-001 §6 (execution modes).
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
