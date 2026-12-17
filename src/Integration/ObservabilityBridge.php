<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Contract\RunAware;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;

/**
 * Stage-level metrics for kariricode/observability (decorator, ADR-008).
 *
 * After each process() call: increment() one of
 * dataflow.stage.<name>.{processed|dropped|stopped} and record()
 * dataflow.stage.<name>.duration_ms, when the meter exposes those methods.
 * Meter failures are swallowed (fail-open); inner exceptions propagate.
 *
 * Buffering and expanding stages cannot be decorated (DF_5112).
 *
 * Preconditions: the meter is optional; increment() and record() are used when
 * present.
 *
 * Thread-safety: no per-run state of its own; the meter decides its own
 * thread-safety.
 *
 * Side effects: records counters and timings through the meter.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Example:
 *
 *    new ObservabilityBridge(new MapStage($fn), $meter)
 *
 * References: OpenTelemetry Metrics.
 *
 * @see https://opentelemetry.io/docs/specs/otel/metrics/
 * @since 4.0.0
 *
 * @api
 */
final class ObservabilityBridge implements StatefulStage, RunAware
{
    public function __construct(
        private readonly Stage   $inner,
        private readonly ?object $meter = null,
    ) {
        if ($inner instanceof BufferingStage || $inner instanceof ExpandingStage) {
            throw StageConfigurationException::undecoratable('observability', $inner->name());
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $start  = hrtime(true);
        $result = $this->inner->process($record);

        if ($this->meter !== null) {
            $this->measure(meter: $this->meter, result: $result, durationMs: (float) (hrtime(true) - $start) / 1_000_000.0);
        }

        return $result;
    }

    #[\Override]
    public function reset(): void
    {
        if ($this->inner instanceof StatefulStage) {
            $this->inner->reset();
        }
    }

    #[\Override]
    public function beginRun(RunContext $run): void
    {
        if ($this->inner instanceof RunAware) {
            $this->inner->beginRun($run);
        }
    }

    #[\Override]
    public function name(): string
    {
        return $this->inner->name();
    }

    private function measure(object $meter, StageResult $result, float $durationMs): void
    {
        $prefix = 'dataflow.stage.' . $this->inner->name();

        try {
            if (method_exists($meter, 'increment')) {
                $meter->increment(match (true) {
                    $result->isTerminal() => "{$prefix}.stopped",
                    $result->isDropped()  => "{$prefix}.dropped",
                    default               => "{$prefix}.processed",
                });
            }

            if (method_exists($meter, 'record')) {
                $meter->record("{$prefix}.duration_ms", $durationMs);
            }
        } catch (\Throwable) {
            // Fail-open: metrics never interrupt the pipeline.
        }
    }
}
