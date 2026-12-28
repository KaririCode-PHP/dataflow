<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Configuration\PipelineSettings;
use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\CheckpointAwareSink;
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
 * (a resumed run would finalize aggregates over a partial dataset) or with
 * an XmlSink (a resumed run could not append to the document).
 *
 * Preconditions: stages is a list of Stage; a checkpoint cannot be combined
 * with a BufferingStage or an XmlSink, a branch included (DF_5104).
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
 * ```php
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\SelectStage;
 *
 * $definition = new PipelineDefinition(
 *     source: new ArraySource([['id' => 1]]),
 *     stages: [SelectStage::fields('id')],
 *     sink: new ArraySink(),
 * );
 *
 * assert($definition->stageCount() === 1 && $definition->name() === 'unnamed');
 * ```
 *
 * References: SPEC-001 §4 (value objects and settings).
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
            throw PipelineConfigurationException::stagesNotAList($name);
        }

        if ($settings->recovery->checkpoint === null) {
            return;
        }

        if (array_any($stages, static fn(Stage $s): bool => $s instanceof BufferingStage)) {
            throw PipelineConfigurationException::checkpointWithBufferingStage($name);
        }

        if ($sink instanceof CheckpointAwareSink && !$sink->canResume()) {
            throw PipelineConfigurationException::checkpointWithXmlSink($name);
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
