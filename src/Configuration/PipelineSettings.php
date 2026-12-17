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
 *    new PipelineSettings(new ExecutionPolicy(batchSize: 1_000), schema: $schema)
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
