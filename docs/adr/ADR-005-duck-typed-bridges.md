# ADR-005: Ecosystem Bridges via Duck Typing

**Status:** Accepted; narrowed by ADR-014  
**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.0

---

## Context

DataFlow integrates with a dozen KaririCode components (validator,
sanitizer, cache, circuit breaker, rate limiter, observability...). Hard
composer dependencies would drag every sibling package into every install
and couple release cycles.

## Decision

Bridges accept `object` and verify the required methods with
`method_exists()` in their constructors, failing fast with a named factory
(`StageException::invalidConfiguration`, DF_5112, or
`SourceException::invalidConfiguration`, DF_5123). The packages are listed
under `suggest` in composer.json. ADR-008 defines the resulting bridge
pattern and taxonomy.

## Alternatives Considered

### Interface extraction into kariricode/contract
Type-safe, but every bridged API would have to be frozen in the contract
package first; rejected for now, revisit once those APIs stabilise.

### Optional composer suggests only, without runtime checks
A mismatched API would fail deep inside a run instead of at construction.

## Consequences

- Zero runtime dependencies beyond ext-json.
- Static analysis cannot see the duck-typed calls: phpstan.neon carries one
  path-scoped ignore rule for `Call to an undefined method object::*()` in
  `src/Integration` and `CachedSource`, documented with this ADR.

## References

- ADR-008 — ecosystem bridge pattern
- PHP manual: method_exists()

## Amendment 5.0.0 (2026-10-01)

Resilience collaborators are now typed against `kariricode/contract`
2.10.0 ports (ADR-014), which also made `kariricode/contract` a runtime
dependency. Duck typing remains for the rule engines, PSR-3, PSR-14 and
PSR-16 shaped collaborators and the meter; the PHPStan ignore and the
Psalm suppression are scoped to those paths only.

## Amendment 6.0.0 (2026-10-02)

Logging, events and caching are typed on PSR-3, PSR-14 and PSR-16 (ADR-019).
Duck typing remains only for the rule engines (validator, sanitizer,
transformer, normalizer, mapper, processor-pipeline) and the meter.
