# ADR-003: StageOutcome Enum for Flow Control

**Status:** Accepted  
**Date:** 2025-11-01  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.0

---

## Context

Pipeline stages need a mechanism to communicate control flow decisions to the pipeline runner. Alternatives include: throw an exception, return a boolean, return null/false, use a dedicated type.

---

## Decision

`StageResult` carries a `StageOutcome` pure enum with four cases: `Continue`, `Skip`, `DeadLetter`, `Stop`. The pipeline runner switches on the outcome to determine the next action.

```php
enum StageOutcome { case Continue; case Skip; case DeadLetter; case Stop; }
```

`StageResult` uses static factories rather than the constructor:

```php
use KaririCode\DataFlow\Core\StageResult;

StageResult::continue($record)         // pass to next stage
StageResult::skip($record, 'reason')   // drop silently
StageResult::deadLetter($record, 'r')  // route to DLQ
StageResult::stop($record)             // halt pipeline
```

---

## Alternatives Considered

### Exception-based flow control
Exceptions are expensive (stack unwinding) and conflate error handling with flow control. Rejected.

### Boolean return
Cannot express the four outcomes without additional out-parameters. Rejected.

---

## Consequences

**Positive**
- All flow decisions are explicit and exhaustive (PHP match on enum is exhaustive)
- Stage authors cannot forget a case
- `StageResult` is a value object; no heap allocation beyond the enum tag

**Negative**
- Four concepts to learn vs. boolean pass/fail

---

## References

- ARFA 1.3 §P1: Immutable State Transformation (result is a value, not side effect)

## Amendment 4.2.0 (2026-09-29)

- `Stop` drops the record that returned it and ends source consumption;
  records admitted earlier in the same batch still run through the remaining
  stages, and buffering stages are still finalized (ADR-009). There is no
  `Retry` outcome; retries belong to `RetryStrategy`.
- Failure semantics: `StageException` → pipeline ErrorPolicy;
  `PipelineException` → halt; any other Throwable is wrapped (ADR-010).
