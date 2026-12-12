<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Attribute;

/**
 * Mark a class as a data pipeline definition.
 *
 * Used by the DataFlowServiceProvider and ClassDiscovery integration
 * to auto-register pipeline definitions.
 *
 * Preconditions: none; declarative metadata read through reflection.
 *
 * Thread-safety: immutable attribute metadata, read through reflection.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): declarative pipeline composition.
 *
 * Example:
 *
 *   #[DataPipeline(name: 'user-import', mode: PipelineMode::Batch)]
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class DataPipeline
{
    public function __construct(
        public string $name,
        public string $description = '',
    ) {}
}
