<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Configuration\PipelineSettings;
use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;

/**
 * Immutable, validated configuration of one pipeline.
 *
 * Invariants are enforced at construction (fail fast): positive batch
 * size and flush interval, non-negative dead-letter capacity, typed stage
 * and observer lists, and no checkpoint combined with a BufferingStage
 * (a resumed run would finalize aggregates over a partial dataset).
 *
 * Preconditions: stages is a list of Stage; a checkpoint cannot be combined
 * with a BufferingStage (DF_5104).
 *
 * Thread-safety: immutable value, but the source, stages and sink it
 * references carry state: share a definition only between runs that do not
 * overlap.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 *    new PipelineDefinition(source: $src, stages: [$filter], sink: $sink)
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class PipelineDefinition
{
    /** @param list<Stage> $stages */
    public function __construct(
        public Source $source,
        public array $stages,
        public Sink $sink,
        public PipelineSettings $settings = new PipelineSettings(),
    ) {
        $name = $settings->instrumentation->name;

        if (!array_is_list($stages) || !array_all($stages, static fn(mixed $s): bool => $s instanceof Stage)) {
            throw PipelineConfigurationException::invalidConfiguration($name, 'stages must be a list of Stage instances');
        }

        if ($settings->recovery->checkpoint !== null && array_any($stages, static fn(Stage $s): bool => $s instanceof BufferingStage)) {
            throw PipelineConfigurationException::invalidConfiguration(
                $name,
                'checkpointing cannot be combined with a BufferingStage (GroupBy/Sort): a resumed run would aggregate a partial dataset',
            );
        }
    }

    public function name(): string
    {
        return $this->settings->instrumentation->name;
    }

    public function hasStages(): bool
    {
        return $this->stages !== [];
    }

    public function stageCount(): int
    {
        return count($this->stages);
    }
}
