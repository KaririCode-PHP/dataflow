# ADR-012: ARFA 1.3 Conformance Level and Error-Code Allocation

**Status:** Accepted; conformance naming superseded by ADR-013  
**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.2

---

## Context

composer.json declared `extra.arfa.level = 2` and the SPEC described
"Level 2 (PHP-FPM/synchronous)". ARFA 1.3 defines Level 1 *Core*
(synchronous; PHP-FPM or CLI), Level 2 *Reactive* (non-blocking event loop
and async I/O required) and Level 3 *Full* (reactive plus worker mode).
DataFlow blocks on file and cURL I/O. Error codes were strings (`DF_5100`)
exposed through a bespoke `getErrorCode()`, unlike the ecosystem's integer
codes.

## Decision

- DataFlow declares Level 1; Level 2 requires a Fiber/event-loop executor
  and is a roadmap item. (Spec V4.3 renames the levels **L1 Structural**
  and **L2 Reactive**; see ADR-013.)
- Errors use the canonical ecosystem scheme: integer code in `getCode()`
  within **5100-5199**, message prefixed `[DF_51xx]`, named factories only
  (no bare `new` at throw sites), hierarchy depth 1 below the abstract
  `DataFlowException`.
- `tests/Conformance/ArfaConformanceTest.php` enforces the structural rules
  (strict types, final classes, readonly value objects and events, pure
  enums, no serialization antipatterns, 72-char section markers, error-code
  uniqueness and range, composer metadata).

## Alternatives Considered

### Keep string codes and `getErrorCode()`
Would diverge from Template, CircuitBreaker, EventDispatcher and the other
components that expose integer codes.

## Consequences

- Breaking: `getErrorCode()` was removed; use `getCode()` (int).
- Conformance regressions now fail CI like behavioural ones.

## References

- ARFA 1.3 §6 Conformance Levels
- KaririCode Code Quality Specification V4.0 §7 (exceptions)
- Ecosystem allocation map in `src/Exception/DataFlowException.php`

## Amendment 5.0.0 (2026-10-01)

Spec V4.3.3 superseded the level names used above: L1 is *Structural*
(P1, P4, P5) and L2 *Reactive* (P1–P5); there is no Level 3. Composer
metadata moved from `extra.arfa` to `extra.kariricode` (ADR-013). The
integer code scheme stands; 5125 and 5134 were added, and every factory
now carries an `ErrorKind`.
