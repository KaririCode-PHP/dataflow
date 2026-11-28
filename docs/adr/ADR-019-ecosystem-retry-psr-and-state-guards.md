# ADR-019: Ecosystem Retry Policy, PSR Collaborators and the State-Guard Family

**Status:** Accepted  
**Date:** 2026-10-02  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 6.0.0  
**Supersedes:** the state-guard mapping of ADR-018; `RetryStrategy` (ADR-014)  
**Narrows:** ADR-005

---

## Context

Three facts from the rest of the ecosystem changed what DataFlow should do:

- kariricode/async-primitives ships `BackoffRetryPolicy`, the
  `Contract\Resilience\RetryPolicy` implementation that kariricode/contract's
  ADR-004 amendment names as the default. `BackoffRetryPolicy::default()`
  makes three attempts with full jitter and never waits less than a
  breaker's `retryAfterSeconds`. Its predicate,
  `RetryConfiguration::isTransient()`, retries a failure outside the
  contract or one of the `Runtime` family, and never the other families.
  DataFlow's own `RetryStrategy` duplicated it with a different default:
  retry every `Throwable`.
- Under that predicate, DataFlow 5.1.0 misclassified two failures. An open
  circuit was reported before calling the breaker, as `recordInvalid`
  (Validation): never retried, although the contract makes the breaker's
  `CallNotPermittedException` a `Runtime` failure with a retry hint. State
  guards were `Runtime` (ADR-018): retried, although a broken precondition
  fails the same way every time. The async stack classifies API misuse as
  `Configuration` and has proposed that reading for contract 2.12.
- kariricode/contract does not cover logging, events or caching on
  purpose: the components use PSR-3, PSR-14 and PSR-16.

## Decision

1. Remove `RetryStrategy` and `ExponentialBackoff`. `withRetry()` takes any
   `RetryPolicy`; the documented choice is
   `BackoffRetryPolicy::default()`. DataFlow does not depend on
   async-primitives: retries stay opt-in.
2. `CircuitBreakerBridge` calls `execute()` without checking `isOpen()`
   first. An open circuit surfaces as the breaker's
   `CallNotPermittedException`; the executor wraps it (DF_5111) and the
   policy sees the original, with its hint.
3. State guards (`alreadyRunning`, `cursorExhausted`, `notOpen`) implement
   the `Configuration` family.
4. `LoggingBridge` takes a PSR-3 `LoggerInterface`, `EventDispatcherBridge`
   and `EventDispatcherObserver` a PSR-14 `EventDispatcherInterface`,
   `CachedSource` a PSR-16 `CacheInterface`. `psr/log`,
   `psr/event-dispatcher` and `psr/simple-cache` become runtime
   dependencies; like kariricode/contract, they hold interfaces only, which
   a conformance test checks. Duck typing remains for the rule engines and
   the meter, which have no PSR.

## Alternatives Considered

### Keep RetryStrategy and change its default to the transient predicate
Two implementations of one formula would still drift; the contract named
one owner.

### Depend on async-primitives for a default policy
A direct dependency between components, for a feature that is off by
default.

### Keep the PSR collaborators duck-typed
The type system now refuses a wrong collaborator at construction, where
5.x refused it with a runtime check or, for a missing method, not at all.

## Consequences

- Breaking: `RetryStrategy`, `ExponentialBackoff` and the duck-typed
  collaborators are gone; state-guard exceptions change family.
- Retries now depend on the policy's predicate: validation and state-guard
  failures are not repeated by `BackoffRetryPolicy`.
- `Version6Test` pins the three behaviours: an open circuit reaches the
  policy as a retriable `Runtime` failure with its hint; a validation
  failure is not retried; every state guard is `Configuration`.

## References

- kariricode/async-primitives: `BackoffRetryPolicy`, `RetryConfiguration::isTransient()`, families ADR
- kariricode/contract 2.11.0: `Exception\*`, `Resilience\*`; ADR-004 amendment
- PSR-3 — https://www.php-fig.org/psr/psr-3/
- PSR-14 — https://www.php-fig.org/psr/psr-14/
- PSR-16 — https://www.php-fig.org/psr/psr-16/
