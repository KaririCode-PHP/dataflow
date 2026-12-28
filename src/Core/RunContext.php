<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\ValueObject\TraceId;

/**
 * Identity of one execution of a pipeline definition: trace id, definition, start.
 *
 * Created by the executor at the start of each run and handed to observers,
 * RunAware stages and every event, so logs, events and metrics of the run
 * correlate on one W3C trace id (ARFA P5).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: begin() reads the clock and, without a propagated trace id,
 * the CSPRNG.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
 * use KaririCode\DataFlow\Core\RunContext;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 *
 * $definition = PipelineBuilder::create()
 *     ->named('order-import')
 *     ->withTraceId('4bf92f3577b34da6a3ce929d0e0e4736')
 *     ->from(new ArraySource([]))
 *     ->into(new NullSink())
 *     ->build();
 *
 * $run = RunContext::begin($definition);
 *
 * assert($run->pipelineName() === 'order-import');
 * assert($run->traceId->value === '4bf92f3577b34da6a3ce929d0e0e4736');
 * ```
 *
 * References: W3C Trace Context.
 *
 * @see https://www.w3.org/TR/trace-context/
 * @since 5.0.0
 *
 * @api
 */
final readonly class RunContext
{
    public function __construct(
        public TraceId $traceId,
        public PipelineDefinition $definition,
        public \DateTimeImmutable $startedAt,
    ) {}

    /** Context for a new run: the definition's trace id, or a fresh one. */
    public static function begin(PipelineDefinition $definition): self
    {
        return new self(
            traceId: $definition->settings->instrumentation->traceId ?? TraceId::generate(),
            definition: $definition,
            startedAt: new \DateTimeImmutable(),
        );
    }

    public function pipelineName(): string
    {
        return $this->definition->name();
    }
}
