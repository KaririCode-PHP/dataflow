# ADR-014: Resilience through kariricode/contract Ports

**Status:** Accepted; RetryStrategy removed by ADR-019  
**Date:** 2026-10-01  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 5.0  
**Narrows:** ADR-005

---

## Context

In 4.2.0 the resilience bridges were duck-typed, and two of them were
wrong against the real components:

- `RateLimiterBridge` cast the limiter's decision to `bool`. The real
  `RateLimitDecision` is an object with properties, so the cast was always
  `true` and the bridge never throttled.
- `RetryStrategy` slept inside `execute()`, while the ecosystem's retry
  contract keeps the policy stateless and lets the caller wait.

`kariricode/contract` 2.10.0 defines the ports:

- `RateLimiter::attempt(string $key, int $cost = 1): RateLimitDecision`,
  with get-only `allowed`, `limit`, `remaining`, `retryAfter`, `resetAfter`.
- `CircuitBreaker::execute(callable): mixed` and `isOpen(): bool`.
- `CallNotPermittedException`, carrying `?int $retryAfterSeconds`.
- `RetryPolicy::shouldRetry(Throwable, int $attempt): bool` and
  `delayMilliseconds(Throwable, int $attempt): int`, with the decorator
  doing the waiting.

## Decision

- `RateLimiterBridge(Source, RateLimiter, ThrottlePolicy)` reads
  `->allowed` and `->retryAfter`; waits within `maxWaitSeconds`, else
  DF_5121; limiter exceptions propagate (fail closed).
- `CircuitBreakerBridge(Stage, CircuitBreaker)` uses `isOpen()` and
  `execute()`. `ManualCircuitBreaker` is not used yet: the circuit-breaker
  component does not implement permits.
- `RetryStrategy` implements `RetryPolicy`. The executor owns the loop and
  the waiting; the policy receives the original cause, not DataFlow's
  wrapper, and never schedules a retry before a breaker's
  `retryAfterSeconds`. `withRetry()` accepts any `RetryPolicy`.
- ADR-005 now covers only collaborators without a contract port: the rule
  engines (the published `Validator`, `Sanitizer` and `Transformer`
  interfaces take one argument and no field rules), PSR-3, PSR-14 and
  PSR-16 shaped collaborators, and the meter.

## Alternatives Considered

### Keep duck typing with the corrected property reads
Works at runtime, but leaves the coupling invisible to static analysis and
contradicts Spec V4.3's rule that inter-component coupling goes through
`kariricode/contract`.

## Consequences

- Runtime dependency: `kariricode/contract ^2.10` (interfaces only, no
  dependencies of its own).
- 2.10.0 has no Packagist tag yet. Until it does, installs need a path
  repository pointing at the 2.10.0 tarball (README, Installation).
  DataFlow was verified against a fixture rebuilt from the published
  2.8.6 plus the exact 2.10.0 `Resilience` signatures; if the tagged
  release differs, the typed bridges are the place to adjust.
- Test doubles implement the real ports, so a signature change breaks the
  suite instead of production.

## References

- kariricode/contract 2.10.0, namespace `KaririCode\Contract\Resilience`
- ADR-005 (duck-typed bridges), ADR-008 (bridge pattern)
- Brooker, "Exponential Backoff And Jitter", AWS Architecture Blog (2015)

## Amendment 6.0.0 (2026-10-02)

`RetryStrategy` and `ExponentialBackoff` are removed: kariricode/async-primitives
ships the ecosystem's `RetryPolicy` (`BackoffRetryPolicy`). `CircuitBreakerBridge`
no longer checks `isOpen()` before `execute()`; an open circuit surfaces as the
breaker's `CallNotPermittedException` (ADR-019).
