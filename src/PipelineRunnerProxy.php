<?php

declare(strict_types=1);

namespace KaririCode\DataFlow;

use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;

/**
 * Immutable fluent façade over PipelineBuilder with build() and run() terminals.
 *
 * Every method returns a new proxy wrapping a new builder, so a partially
 * configured pipeline can be branched without aliasing.
 *
 * Preconditions: run() requires a source and a sink (DF_5100, DF_5101).
 *
 * Thread-safety: immutable fluent wrapper: every call returns a new proxy.
 *
 * Side effects: run() executes the pipeline; every other method returns a
 * new proxy.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $base = DataFlow::pipeline()->named('order-export')->from(new ArraySource([['id' => 1]]));
 * $sink = new ArraySink();
 *
 * $definition = $base->into($sink)->build();   // $base has no sink and can be reused
 * $result = DataFlow::run($definition);
 *
 * assert($definition->name() === 'order-export' && $result->writtenCount === 1);
 * ```
 *
 * References: SPEC-001 §2 (architecture).
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class PipelineRunnerProxy
{
    public function __construct(
        private PipelineBuilder $builder,
    ) {}

    public function named(string $name): self
    {
        return new self($this->builder->named($name));
    }

    public function from(Source $source): self
    {
        return new self($this->builder->from($source));
    }

    public function pipe(Stage $stage): self
    {
        return new self($this->builder->pipe($stage));
    }

    public function into(Sink $sink): self
    {
        return new self($this->builder->into($sink));
    }

    public function inMode(PipelineMode $mode): self
    {
        return new self($this->builder->inMode($mode));
    }

    public function onError(ErrorPolicy $policy): self
    {
        return new self($this->builder->onError($policy));
    }

    public function withBatchSize(int $size): self
    {
        return new self($this->builder->withBatchSize($size));
    }

    public function withSchema(PipelineSchema $schema): self
    {
        return new self($this->builder->withSchema($schema));
    }

    /** @param callable(int $processed, int $total): void $callback */
    public function withProgressReporter(callable $callback): self
    {
        return new self($this->builder->withProgressReporter($callback));
    }

    public function withRetry(RetryPolicy $retry): self
    {
        return new self($this->builder->withRetry($retry));
    }

    public function withDeadLetterCapacity(int $capacity): self
    {
        return new self($this->builder->withDeadLetterCapacity($capacity));
    }

    public function flushEvery(int $milliseconds): self
    {
        return new self($this->builder->flushEvery($milliseconds));
    }

    public function withCheckpoint(Checkpoint $checkpoint): self
    {
        return new self($this->builder->withCheckpoint($checkpoint));
    }

    public function observedBy(PipelineObserver $observer): self
    {
        return new self($this->builder->observedBy($observer));
    }

    public function withTraceId(string $traceId): self
    {
        return new self($this->builder->withTraceId($traceId));
    }

    // ── Terminals ────────────────────────────────────────────────────────

    public function build(): PipelineDefinition
    {
        return $this->builder->build();
    }

    public function run(): PipelineResult
    {
        return (new BatchPipeline($this->builder->build()))->run();
    }
}
