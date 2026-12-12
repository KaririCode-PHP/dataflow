<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Attribute;

/**
 * Mark a class as a named pipeline stage for auto-registration.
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
 *   #[PipelineStage(order: 1, enabled: true)]
 *
 * Metadata only: DataFlow never reads this attribute at runtime. It is
 * consumed by ecosystem tooling (kariricode/class-discovery, DI
 * registration) to locate and describe pipeline classes.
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
