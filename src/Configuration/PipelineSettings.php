<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Core\Schema\PipelineSchema;

/**
 * Every tunable of a pipeline, grouped by concern (Parameter Object).
 *
 * Preconditions: none beyond those of its parts.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\ExecutionPolicy;
 * use KaririCode\DataFlow\Configuration\PipelineSettings;
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Schema\PipelineSchema;
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $settings = new PipelineSettings(
 *     execution: new ExecutionPolicy(batchSize: 100),
 *     schema: PipelineSchema::define()->column('cents', SchemaType::Integer),
 * );
 * $sink = new ArraySink();
 * $orders = new ArraySource([['cents' => '990']]);
 *
 * DataFlow::run(new PipelineDefinition($orders, [], $sink, $settings));
 *
 * assert($sink->payloads() === [['cents' => 990]]);
 * ```
 *
 * References: Fowler, "Introduce Parameter Object" (Refactoring, 2018).
 *
 * @see https://refactoring.com/catalog/introduceParameterObject.html
 * @since 5.0.0
 *
 * @api
 */
final readonly class PipelineSettings
{
    public function __construct(
        public ExecutionPolicy $execution = new ExecutionPolicy(),
        public RecoveryPolicy $recovery = new RecoveryPolicy(),
        public Instrumentation $instrumentation = new Instrumentation(),
        public ?PipelineSchema $schema = null,
    ) {}
}
