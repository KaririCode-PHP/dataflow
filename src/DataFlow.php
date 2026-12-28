<?php

declare(strict_types=1);

namespace KaririCode\DataFlow;

use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;

/**
 * Starts an import, export or transformation: a pipeline that reads
 * records from a source, passes them through stages and writes them to a
 * sink.
 *
 * Preconditions: a pipeline needs a source and a sink before it runs
 * (DF_5100, DF_5101).
 *
 * Thread-safety: stateless static entry points.
 *
 * Side effects: run() and the proxy's run() execute the pipeline, with the
 * source's and the sink's I/O; the other methods only build values.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\FilterStage;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $sink = new ArraySink();
 *
 * $result = DataFlow::pipeline()
 *     ->named('lead-import')
 *     ->from(new ArraySource([['email' => 'ana@example.com'], ['email' => '']]))
 *     ->pipe(new FilterStage(static fn(array $lead): bool => $lead['email'] !== ''))
 *     ->into($sink)
 *     ->run();
 *
 * assert($result->writtenCount === 1 && $result->skippedCount === 1);
 * ```
 *
 * References: SPEC-001 §2 (architecture).
 *
 * @since 4.0.0
 *
 * @api
 */
final class DataFlow
{
    private function __construct() {}

    /**
     * Start an immutable fluent pipeline definition.
     *
     * Primary entry point: chain configuration calls, then build() or run().
     */
    public static function pipeline(): PipelineRunnerProxy
    {
        return new PipelineRunnerProxy(PipelineBuilder::create());
    }

    /** Execute a pre-built PipelineDefinition (retry policy included in it). */
    public static function run(PipelineDefinition $definition): PipelineResult
    {
        return (new BatchPipeline($definition))->run();
    }
}
