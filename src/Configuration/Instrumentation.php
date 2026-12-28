<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Configuration;

use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\ValueObject\TraceId;

/**
 * Identity and telemetry of a pipeline: name, observers, progress and trace id.
 *
 * Without a trace id each run generates its own; with one (propagated from
 * an upstream request) every signal of the run joins that trace.
 *
 * Preconditions: observers is a list of PipelineObserver (DF_5104).
 *
 * Thread-safety: immutable; the progress callback must be safe to call
 * from the run that owns it.
 *
 * Side effects: none; the progress callback runs later, inside the executor.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Configuration\Instrumentation;
 * use KaririCode\DataFlow\Configuration\PipelineSettings;
 * use KaririCode\DataFlow\Core\PipelineDefinition;
 * use KaririCode\DataFlow\Core\Sink\NullSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $seen = [];
 * $instrumentation = new Instrumentation(
 *     name: 'import-users',
 *     progress: static function (int $processed, int $total) use (&$seen): void {
 *         $seen[] = "{$processed}/{$total}";
 *     },
 * );
 * $users = new ArraySource([['id' => 1], ['id' => 2]]);
 * $settings = new PipelineSettings(instrumentation: $instrumentation);
 * DataFlow::run(new PipelineDefinition($users, [], new NullSink(), $settings));
 *
 * assert($seen === ['2/2']);
 * ```
 *
 * References: SPEC-001 §14 (observability); ADR-015.
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class Instrumentation
{
    /** @var (\Closure(int, int): void)|null */
    public ?\Closure $progress;

    /**
     * @param list<PipelineObserver>          $observers
     * @param (callable(int, int): void)|null $progress  (processed, total|-1)
     */
    public function __construct(
        public string $name = 'unnamed',
        public array $observers = [],
        ?callable $progress = null,
        public ?TraceId $traceId = null,
    ) {
        $this->progress = $progress === null ? null : $progress(...);

        if (!array_is_list($observers) || !array_all($observers, static fn(mixed $o): bool => $o instanceof PipelineObserver)) {
            throw PipelineConfigurationException::observersNotAList($name);
        }
    }
}
