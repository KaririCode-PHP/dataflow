<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;

/**
 * An executable pipeline binding a source, stage sequence and sink.
 *
 * Preconditions: run() is not re-entrant (DF_5103); isRunning() is its canX
 * companion.
 *
 * Thread-safety: implementations guard run() against re-entrance; one run at a
 * time per instance.
 *
 * Side effects: run() performs the source's and the sink's I/O and notifies
 * the observers.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 *
 * $sink = new ArraySink();
 * $definition = new PipelineDefinition(new ArraySource([['id' => 1]]), [], $sink);
 * $pipeline = new BatchPipeline($definition);   // a Pipeline
 *
 * $result = $pipeline->run();
 *
 * assert($result->writtenCount === 1 && !$pipeline->isRunning());
 * ```
 *
 * References: SPEC-001 §5 (execution model).
 *
 * @since 4.0.0
 *
 * @api
 */
interface Pipeline
{
    /**
     * Execute the pipeline synchronously and return an immutable result.
     *
     * @throws \KaririCode\DataFlow\Exception\PipelineException
     */
    public function run(): PipelineResult;

    /** Expose the pipeline's definition (source, stages, sink, options). */
    public function definition(): PipelineDefinition;

    /** canX companion of the re-entrancy guard (DF_5103). */
    public function isRunning(): bool;
}
