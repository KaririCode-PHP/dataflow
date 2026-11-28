# ADR-013: Migration to KaririCode Spec V4.3.3

**Status:** Accepted  
**Date:** 2026-10-01  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 5.0  
**Supersedes:** ADR-012 (conformance level naming)  
**Superseded in part by:** ADR-018 (exception families, 5.1.0)

---

## Context

DataFlow 4.2.0 was verified against the Code Quality Specification V4.0
and declared ARFA "Level 1 (Core)". The KaririCode Specification moved to
V4.3.3, which changes what conformance means:

- **Levels (§4).** L1 *Structural* requires P1, P4 and P5; L2 *Reactive*
  requires P1–P5 with non-blocking I/O. P3 requires L2.
- **Metadata (§4, E-044).** `extra.kariricode` declares `arfa` and `asvs`
  (gate G4) and, recommended, the `spec` version.
- **Error model (§8).** Domain Result objects for expected outcomes; the
  `Contract\Exception\*` hierarchy for configuration, not-found, protocol
  and runtime failures; every state guard paired with a `canX()` query;
  security paths fail closed; messages never echo rejected values (E-047).
- **Budgets (§13).** Cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3,
  parameters ≤ 4 (else a Parameter Object), public methods ≤ 10 (soft).
- **Documentation (§17).** Every type states its role, preconditions,
  thread-safety, an example and references.
- **Antipatterns (§18, E-040, E-042).** No zero-argument `getX()` or
  `setX()`; no hooks on readonly state.
- **Gates (§29.1).** Eight composer scripts: `phpstan` (max), `cs-check`
  (PER-CS 3.1), `complexity`, `test`, `infection` (MSI ≥ 80 %),
  `test-conformance`, `psalm` (strict), `security`.

One rule cannot be met as written: `kariricode/contract` does not publish
`Contract\Exception\*` (nor `Contract\Result\*`). Packagist 2.8.6 ships the
DataStructure, DI, Logging, Processor, Sanitizer, Serializer, Transformer
and Validator namespaces; 2.9.0 and 2.10.0 add Environment, Configuration
and Resilience.

## Decision

1. Declare **L1 Structural** with P1, P2 (Result-carrier form, allowed at
   L1), P4 and P5; remove every P3 claim.
2. `extra.kariricode` = ARFA 1.3 level 1, ASVS 5.0 level 2, spec 4.3.3.
3. Carry the §8.1 failure class as data: every exception factory sets an
   `ErrorKind`. Codes stay stable; two are added: 5125 (`protocolError`,
   Protocol) and 5134 (`notOpen`, StateGuard). Every state guard has a
   `canX()` query (`isRunning()`, `canBuild()`, `valid()`, `isOpen()`).
4. Meet the parameter budget with Parameter Objects
   (`PipelineSettings` and its parts, `CsvDialect`, `XmlLayout`,
   `HttpPagination`, `HttpOptions`, `ThrottlePolicy`, `ExponentialBackoff`,
   `RecordCounts`, `RunOutcome`, `Presence`).
5. Enforce the gates with: PHPStan level max; Psalm errorLevel 1;
   PHP-CS-Fixer `@PER-CS`; PHPMD (cyclomatic, parameters) plus the
   cognitive-complexity PHPStan extension plus a tokenizer nesting check in
   the conformance suite; Infection with pcov; PHPUnit groups for security.

| `ErrorKind` | Spec V4.3 §8.1 category | Future `implements` |
|-------------|-------------------------|---------------------|
| Configuration | configuration error | `Contract\Exception\Configuration` |
| NotFound | resource required but absent | `Contract\Exception\NotFound` |
| Validation | invalid record or value | `Contract\Exception\Validation` |
| Protocol | peer violated its protocol | `Contract\Exception\Protocol` |
| Runtime | infrastructure or processing fault | `Contract\Exception\Runtime` |
| StateGuard | caller broke a precondition (fail fast, `canX()`) | to be decided when the contract defines it |

## Alternatives Considered

### Define `Contract\Exception\*` interfaces inside DataFlow
Rejected: a component would invent shared contracts that belong to
`kariricode/contract`, and every sibling would need to agree on them.

### Split the exception classes by kind
Rejected for 5.0: the executor routes by area (`StageException` follows
the ErrorPolicy; `PipelineException` halts). Splitting by kind would
multiply classes without changing behaviour; `ErrorKind` gives callers
the same branching today.

## Consequences

- Breaking changes for 4.x users (CHANGELOG 5.0.0, README upgrade guide).
- Codes 5111 and 5130 each cover a Runtime and a Validation factory; the
  kind tells them apart.
- Soft budget: `PipelineBuilder` and `PipelineRunnerProxy` exceed ten
  public methods. Both are one responsibility, the fluent configuration
  surface; splitting them would scatter the API. Recorded as a judgment
  call in the compliance report.
- Psalm runs with three scoped exceptions, documented in `psalm.xml`.

## References

- KaririCode Specification V4.3.3 §4, §8, §13, §17, §18, §29; errata E-040 … E-047
- docs/quality/QD-V433-COMPLIANCE.md — measured gates
- ADR-014 (resilience ports), ADR-015 (run context and redaction)

## Amendment 5.1.0 (2026-10-02)

kariricode/contract 2.11.0 published `Contract\Exception\*`. Decision 3
is superseded by ADR-018: every exception now implements one family, and
`ErrorKind` refines it.
