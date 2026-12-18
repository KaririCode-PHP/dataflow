# ADR-018: kariricode/contract Exception Families

**Status:** Accepted; state-guard mapping superseded by ADR-019; the class layout amended by ADR-021 (areas are interfaces, leaves extend the kariricode/exception bases) and by ADR-022 (one final class per failure)  
**Date:** 2026-10-02  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 5.1.0  
**Supersedes:** the `ErrorKind`-only decision of ADR-013 (§3)

---

## Context

ADR-013 carried the failure class as data (`ErrorKind`) because
`Contract\Exception\*` did not exist. kariricode/contract 2.11.0 now ships
six marker families — Validation, NotFound, Configuration, Protocol,
ContainerFailure, Runtime — under `ExceptionInterface`, with the rule that
each exception implements exactly one family, so that an edge maps
failures (422, 404, 500, 400, 503) without knowing the component.

DataFlow's area classes mix families: `SourceException` has configuration,
not-found, protocol and runtime factories. One class cannot implement one
family per factory.

## Decision

- The four area classes (`PipelineException`, `StageException`,
  `SourceException`, `SinkException`) become abstract; every factory
  instantiates a final leaf that implements exactly one family, for
  example `SourceNotFoundException implements Contract\Exception\NotFound`.
  Thirteen leaves cover the families the factories use.
- `ErrorKind` stays on every exception and refines the family.
  `StateGuard` (a broken precondition with a `canX()` query) maps to the
  `Runtime` family: the contract has no state-guard family, and a broken
  guard is a fault of the running program. This mapping is raised with the
  contract as an open question.
- Codes, messages and factories are unchanged; `catch (SourceException)`
  still catches every source failure. A conformance test calls all 26
  factories and checks that each result implements exactly the family of
  its kind.
- `DataFlowServiceProvider` implements `Contract\DI\ServiceProvider`.
- `kariricode/contract` requirement: `^2.11`.

## Alternatives Considered

### Keep ErrorKind only
The edge would still need DataFlow-specific knowledge; the families exist
precisely to remove it.

### One class per family, without area classes
Breaks `catch (SourceException)` in every caller and loses the area, which
the executor uses for routing.

## Consequences

- Inheritance depth becomes 2 (leaf → area → DataFlowException), the limit
  of Spec V4.3.3 §29.2; the conformance check now enforces ≤ 2.
- Code that instantiated an area class directly (`new SourceException(…)`)
  breaks; the documented API was always the factories.
- Logs and `get_class()` show the leaf (`StageRuntimeException`), not the
  area.

## References

- kariricode/contract 2.11.0, ADR-005 (shared cross-cutting contracts)
- KaririCode Specification V4.3.3 §8.1, §8.4, §29.2
- ADR-013 (Spec V4.3.3 migration)

## Amendment 6.0.0 (2026-10-02)

State guards implement the `Configuration` family, not `Runtime`: under the
ecosystem's retry predicate a `Runtime` failure is repeated, and a broken
precondition fails the same way every time (ADR-019).
