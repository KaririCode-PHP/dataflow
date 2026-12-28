<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Pipeline;

use KaririCode\DataFlow\Exception\InvalidBatchSizeException;
use KaririCode\DataFlow\Exception\MissingSinkException;
use KaririCode\DataFlow\Exception\MissingSourceException;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\DataFlow\Configuration\ExecutionPolicy;
use KaririCode\DataFlow\Configuration\Instrumentation;
use KaririCode\DataFlow\Configuration\PipelineSettings;
use KaririCode\DataFlow\Configuration\RecoveryPolicy;
use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\PipelineDefinition;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\ValueObject\TraceId;

/**
 * Describes a pipeline step by step (source, schema, stages, sink, error
 * policy and recovery) and builds the PipelineDefinition that a run executes.
 *
 * Every method returns a modified clone; the receiver never changes, so a
 * partially configured builder can be shared and branched safely. Invalid
 * values fail fast in the wither that receives them; cross-field
 * invariants are enforced by PipelineDefinition at build().
 *
 * Preconditions: build() requires a source and a sink (DF_5100, DF_5101);
 * canBuild() answers in advance.
 *
 * Thread-safety: every wither returns a modified clone, so a partially
 * configured builder can be shared and extended safely.
 *
 * Side effects: none; every configuration method returns a new builder.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 *
 * $builder = PipelineBuilder::create()->named('order-import');
 * $complete = $builder->from(new ArraySource([['id' => 1]]))->into(new NullSink());
 *
 * assert(!$builder->canBuild());   // each call returns a copy
 * assert($complete->build()->name() === 'order-import');
 * ```
 *
 * References: Fowler, "Introduce Parameter Object".
 *
 * @see https://refactoring.com/catalog/introduceParameterObject.html
 * @since 4.0.0
 *
 * @api
 */
final class PipelineBuilder
{
    private ?Source $source = null;

    /** @var list<Stage> */
    private array $stages = [];

    private ?Sink $sink = null;
    private PipelineMode $mode = PipelineMode::Batch;
    private ErrorPolicy $errorPolicy = ErrorPolicy::DeadLetter;
    private int $batchSize = 500;
    private string $name = 'unnamed';
    private ?PipelineSchema $schema = null;

    /** @var (\Closure(int, int): void)|null */
    private ?\Closure $progressCallback = null;

    private ?RetryPolicy $retry = null;
    private ?TraceId $traceId = null;
    private int $deadLetterCapacity = 10_000;
    private int $flushIntervalMs = 1_000;
    private ?Checkpoint $checkpoint = null;

    /** @var list<PipelineObserver> */
    private array $observers = [];

    private function __construct() {}

    public static function create(): self
    {
        return new self();
    }

    // ── Withers (each returns a modified clone) ──────────────────────────

    public function named(string $name): self
    {
        $clone = clone $this;
        $clone->name = $name;
        return $clone;
    }

    public function from(Source $source): self
    {
        $clone = clone $this;
        $clone->source = $source;
        return $clone;
    }

    public function pipe(Stage $stage): self
    {
        $clone = clone $this;
        $clone->stages[] = $stage;
        return $clone;
    }

    public function into(Sink $sink): self
    {
        $clone = clone $this;
        $clone->sink = $sink;
        return $clone;
    }

    public function inMode(PipelineMode $mode): self
    {
        $clone = clone $this;
        $clone->mode = $mode;
        return $clone;
    }

    public function onError(ErrorPolicy $policy): self
    {
        $clone = clone $this;
        $clone->errorPolicy = $policy;
        return $clone;
    }

    public function withBatchSize(int $size): self
    {
        if ($size < 1) {
            throw InvalidBatchSizeException::belowOne($size);
        }

        $clone = clone $this;
        $clone->batchSize = $size;
        return $clone;
    }

    /** Validate and coerce every source record before the first stage. */
    public function withSchema(PipelineSchema $schema): self
    {
        $clone = clone $this;
        $clone->schema = $schema;
        return $clone;
    }

    /**
     * Invoked every batchSize records and once at the end of the run.
     *
     * @param callable(int $processed, int $total): void $callback  $total is -1 when unknown
     */
    public function withProgressReporter(callable $callback): self
    {
        $clone = clone $this;
        $clone->progressCallback = $callback(...);
        return $clone;
    }

    /** Retry record-level stage failures with exponential backoff. */
    public function withRetry(RetryPolicy $retry): self
    {
        $clone = clone $this;
        $clone->retry = $retry;
        return $clone;
    }

    /** Maximum dead-letter records retained in memory (0 keeps only the count). */
    public function withDeadLetterCapacity(int $capacity): self
    {
        if ($capacity < 0) {
            throw PipelineConfigurationException::deadLetterCapacityNegative($this->name);
        }

        $clone = clone $this;
        $clone->deadLetterCapacity = $capacity;
        return $clone;
    }

    /** Maximum latency between sink flushes in MicroBatch mode. */
    public function flushEvery(int $milliseconds): self
    {
        if ($milliseconds < 1) {
            throw PipelineConfigurationException::flushIntervalBelowOne($this->name);
        }

        $clone = clone $this;
        $clone->flushIntervalMs = $milliseconds;
        return $clone;
    }

    /** Resume after a crash from the last flushed batch (at-least-once). */
    public function withCheckpoint(Checkpoint $checkpoint): self
    {
        $clone = clone $this;
        $clone->checkpoint = $checkpoint;
        return $clone;
    }

    /** Register a lifecycle observer (onStart / onComplete / onFailure). */
    public function observedBy(PipelineObserver $observer): self
    {
        $clone = clone $this;
        $clone->observers[] = $observer;
        return $clone;
    }

    /** W3C trace id propagated from an upstream request (32 lowercase hex). */
    public function withTraceId(string $traceId): self
    {
        $clone = clone $this;
        $clone->traceId = TraceId::from($traceId);

        return $clone;
    }

    // ── Build ────────────────────────────────────────────────────────────

    /** canX companion of build(): true when a source and a sink are set. */
    public function canBuild(): bool
    {
        return $this->source !== null && $this->sink !== null;
    }

    public function build(): PipelineDefinition
    {
        if ($this->source === null) {
            throw MissingSourceException::forPipeline($this->name);
        }

        if ($this->sink === null) {
            throw MissingSinkException::forPipeline($this->name);
        }

        return new PipelineDefinition(source: $this->source, stages: $this->stages, sink: $this->sink, settings: new PipelineSettings(
            execution: new ExecutionPolicy(mode: $this->mode, batchSize: $this->batchSize, errorPolicy: $this->errorPolicy, flushIntervalMs: $this->flushIntervalMs),
            recovery: new RecoveryPolicy(retry: $this->retry, deadLetterCapacity: $this->deadLetterCapacity, checkpoint: $this->checkpoint),
            instrumentation: new Instrumentation(name: $this->name, observers: $this->observers, progress: $this->progressCallback, traceId: $this->traceId),
            schema: $this->schema,
        ));
    }
}
