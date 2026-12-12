# ADR-008: Ecosystem Bridge Pattern (V4.1)

**Status:** Accepted  
**Date:** 2026-03  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**ARFA Alignment:** P4 (Protocol Agnosticism)

## Context

KaririCode has 10+ components (Validator, Sanitizer, Transformer, Normalizer, Mapper,
EventDispatcher, Logger, Cache, RateLimiter, CircuitBreaker). DataFlow should leverage
all of them as pipeline stages without introducing circular dependencies or hard
`require` entries in composer.json.

## Decision

All ecosystem integrations use **constructor-time duck-typing** via `method_exists()`.

### Pattern

```php
public function __construct(object $component, ...) {
    foreach (['validate', 'sanitize', ...] as $method) {
        if (!method_exists($component, $method)) {
            throw new \InvalidArgumentException("...");
        }
    }
}
```

- No `instanceof` checks — avoids needing `use` imports of optional packages.
- No `interface` type hints on constructor parameters — avoids composer require.
- Failure is immediate and descriptive at construction time, not at first `process()`.

### Bridge taxonomy

| Bridge | Category | Wraps |
|--------|----------|-------|
| ValidatorBridge | Stage | kariricode/validator |
| SanitizerBridge | Stage | kariricode/sanitizer |
| TransformerBridge | Stage | kariricode/transformer |
| NormalizerBridge | Stage | kariricode/normalizer |
| MapperBridge | Stage | kariricode/mapper |
| EventDispatcherBridge | Stage decorator | kariricode/event-dispatcher (PSR-14) |
| LoggingBridge | Stage decorator | PSR-3 Logger (kariricode/logging or any PSR-3) |
| ProcessorPipelineBridge | Stage | kariricode/processor-pipeline |
| CircuitBreakerBridge | Stage decorator | kariricode/circuit-breaker |
| ObservabilityBridge | Stage decorator | kariricode/observability |
| CachedSource | Source decorator | kariricode/cache (PSR-16 compatible) |
| RateLimiterBridge | Source decorator | kariricode/rate-limiter |

### Decorator vs. direct Stage

`EventDispatcherBridge` and `LoggingBridge` wrap an inner `Stage` (decorator pattern).
This allows composing multiple cross-cutting concerns without inheritance:

```php
use KaririCode\DataFlow\Integration\EventDispatcherBridge;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;

new LoggingBridge(
    $logger,
    new EventDispatcherBridge($dispatcher,
        new ValidatorBridge($validator, $rules),
        'pipeline-name'
    )
)
```

## Consequences

- Zero circular dependencies — DataFlow `require` section stays `{"php": ">=8.4"}`.
- All ecosystem packages are in `suggest` with descriptive messages.
- Bridges are testable with anonymous classes in unit tests (no real packages needed).
- ARFA 1.3 P4 (Protocol Agnosticism) satisfied: DataFlow has no knowledge of
  specific component implementations.

## Amendment 4.2.0 (2026-09-29)

- Bridge-level `ErrorPolicy::Fail` now halts (DF_5110) through
  `PolicyRouter`, shared by the rule-engine bridges.
- Engine results must be an array or expose `getData(): array`; unknown
  shapes raise DF_5112 instead of silently keeping the old payload.
- Decorating bridges refuse BufferingStage/ExpandingStage inner stages and
  forward `reset()`; CircuitBreakerBridge surfaces rejections as exceptions
  so the pipeline policy applies.

### Alternatives Considered
See ADR-005 (duck typing vs. contract extraction).

### References
- ADR-005, ADR-010
