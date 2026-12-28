<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Contract\RunAware;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Guards a stage that calls an external service with kariricode/circuit-breaker.
 *
 * The inner call runs through the breaker's execute(). An open circuit
 * surfaces as the breaker's CallNotPermittedException (contract Runtime
 * family, with its retryAfterSeconds hint): the executor wraps it as DF_5111,
 * a RetryPolicy sees the original exception, and the ErrorPolicy routes the
 * record. Inner failures surface the same way.
 *
 * Buffering and expanding stages cannot be decorated (DF_5112).
 *
 * Preconditions: the inner stage is neither buffering nor expanding
 * (DF_5112); an open circuit or an inner failure surfaces as StageException
 * and follows the ErrorPolicy.
 *
 * Thread-safety: no state of its own; the breaker keeps the circuit state
 * (shared across workers when store-backed).
 *
 * Side effects: each call goes through the breaker, which records the
 * outcome and may open or close the circuit.
 *
 * Spec V4.3 §8.1: infrastructure faults are contained at the edge (circuit breaker).
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Resilience\CircuitBreaker;
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\EnrichStage;
 * use KaririCode\DataFlow\Integration\CircuitBreakerBridge;
 *
 * $breaker = new class implements CircuitBreaker {
 *     public int $calls = 0;
 *     public function execute(callable $operation): mixed
 *     {
 *         ++$this->calls;
 *         return $operation();
 *     }
 *     public function isOpen(): bool { return false; }
 * };
 * $geocode = new EnrichStage(static fn(array $a): array => ['state' => 'CE']);
 * $stage = new CircuitBreakerBridge($geocode, $breaker);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['city' => 'Crato']));
 *
 * assert($breaker->calls === 1 && $result->record->payload()['state'] === 'CE');
 * ```
 *
 * References: Fowler, "CircuitBreaker".
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 * @since 4.0.0
 *
 * @api
 */
final readonly class CircuitBreakerBridge implements StatefulStage, RunAware
{
    public function __construct(
        private Stage $inner,
        private CircuitBreaker $circuitBreaker,
    ) {
        if ($inner instanceof BufferingStage || $inner instanceof ExpandingStage) {
            throw StageConfigurationException::undecoratable('circuit-breaker', $inner->name());
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $result = $this->circuitBreaker->execute(fn(): StageResult => $this->inner->process($record));

        if (!$result instanceof StageResult) {
            throw StageConfigurationException::circuitBreakerResultUnsupported($this->inner->name(), $result);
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
}
