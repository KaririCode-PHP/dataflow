<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Exception;

use KaririCode\DataFlow\Enum\ErrorKind;

/**
 * Base exception of the DataFlow component.
 *
 * Every factory passes an integer code (5100-5199) that `getCode()`
 * returns; the message carries the same code as a `[DF_51xx]` prefix so
 * logs and dead-letter reasons remain greppable.
 *
 * Error code ranges:
 *   5100-5109  Pipeline configuration and lifecycle
 *   5110       Stage failure that halts the pipeline (Fail policy)
 *   5111-5119  Stage execution and configuration
 *   5120-5129  Source errors
 *   5130-5139  Sink errors
 *
 * Ecosystem allocation (non-overlapping, partial map):
 *   1000-1499  AsyncHelper
 *   2000-2499  EventLoop
 *   3000-3049  Async
 *   4000-4099  Queue
 *   5100-5199  DataFlow (this package)
 *   7000-7099  Template
 *   7100-7199  CircuitBreaker
 *   8100-8199  EventDispatcher
 *   8200-8249  Observability
 *   8300-8399  RateLimiter
 *   9100-9199  I18n
 *   9200-9399  CLI
 *
 * Messages never carry record values (Spec V4.3.3 E-047): they name stages,
 * record indices, fields and codes; a wrapped foreign message is the caller's
 * own text. Every factory declares an ErrorKind (Spec V4.3 §8.1).
 *
 * Preconditions: instances are created only through the named factories
 * (Spec V4.3 §8); messages never echo record values (E-047).
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P5 (Continuous Observability): stable, machine-readable codes.
 *
 * Spec V4.0 §7: named factories only; no bare `new` at throw sites;
 * hierarchy depth within the component is 1.
 *
 * Example:
 *
 *    try { $pipeline->run(); } catch (DataFlowException $e) { $transient = $e->kind === ErrorKind::Runtime; }
 *
 * @since 4.0.0
 */
abstract class DataFlowException extends \RuntimeException
{
    /** Failure class per Spec V4.3 §8.1; branch on it instead of parsing messages. */
    public readonly ErrorKind $kind;

    final public function __construct(string $message, int $code, ErrorKind $kind, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->kind = $kind;
    }

    protected static function make(int $code, ErrorKind $kind, string $message, ?\Throwable $previous = null): static
    {
        return new static(sprintf('[DF_%04d] %s', $code, $message), $code, $kind, $previous);
    }
}
