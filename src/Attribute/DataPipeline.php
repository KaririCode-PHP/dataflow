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
 * ```php
 * use KaririCode\DataFlow\Attribute\DataPipeline;
 *
 * #[DataPipeline(name: 'order-import', description: 'Loads the daily orders')]
 * final class OrderImport {}
 *
 * $attribute = new ReflectionClass(OrderImport::class)->getAttributes(DataPipeline::class)[0];
 *
 * assert($attribute->newInstance()->name === 'order-import');
 * ```
 *
 * References: SPEC-001 §3 (contracts and attributes).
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
