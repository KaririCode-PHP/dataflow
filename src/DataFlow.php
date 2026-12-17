<?php

declare(strict_types=1);

namespace KaririCode\DataFlow;

use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;

/**
 * Façade and entry point for KaririCode\DataFlow.
 *
 * DataFlow provides a single static entry point for creating and
 * running pipelines, hiding the wiring of BatchPipeline and PipelineBuilder
 * from application code.
 *
 * QUICK START
 * -----------
 *   use KaririCode\DataFlow\DataFlow;
 *   use KaririCode\DataFlow\Core\Source\CsvSource;
 *   use KaririCode\DataFlow\Core\Sink\JsonSink;
 *   use KaririCode\DataFlow\Core\Stage\FilterStage;
 *   use KaririCode\DataFlow\Core\Stage\MapStage;
 *
 *   $result = DataFlow::pipeline()
 *       ->named('csv-to-json')
 *       ->from(new CsvSource('/data/users.csv'))
 *       ->pipe(new FilterStage(fn($p) => !empty($p['email'])))
 *       ->pipe(new MapStage(fn($p) => [...$p, 'email' => strtolower($p['email'])]))
 *       ->into(new JsonSink('/data/users.jsonl'))
 *       ->run();
 *
 *   echo $result->summary();
 *
 * Preconditions: none.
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
 *    DataFlow::pipeline()
 *    ->named('csv-to-json')
 *    ->from(new CsvSource('/data/in.csv'))
 *    ->pipe(new FilterStage(fn($p) => !empty($p['email'])))
 *    ->into(new JsonSink('/data/out.jsonl'))
 *    ->run();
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
