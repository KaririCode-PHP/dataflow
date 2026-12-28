<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Attribute;

/**
 * Names a stage class and gives it a priority, for the application's own
 * registry or container.
 *
 * Preconditions: none; declarative metadata read through reflection.
 *
 * Thread-safety: immutable attribute metadata, read through reflection.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): declarative stage composition.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Attribute\PipelineStage;
 *
 * #[PipelineStage(name: 'normalize-email', priority: 10)]
 * final class NormalizeEmail {}
 *
 * $attribute = new ReflectionClass(NormalizeEmail::class)->getAttributes(PipelineStage::class)[0];
 *
 * // DataFlow never reads it: your registry or container does, as here
 * assert($attribute->newInstance()->priority === 10);
 * ```
 *
 * Metadata only: DataFlow never reads this attribute, so the attribute
 * alone registers nothing.
 *
 * References: SPEC-001 §3 (contracts and attributes).
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class PipelineStage
{
    public function __construct(
        public string $name,
        public int $priority = 0,
    ) {}
}
