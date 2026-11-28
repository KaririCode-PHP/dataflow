# ADR-004: Dead-Letter Queue for Failed Records

**Status:** Accepted  
**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.0

---

## Context

A record that fails a stage, violates the schema or is malformed at the
source must not abort a whole batch (unless the pipeline says so) and must
not disappear. Operators need to inspect failures after the run, grouped by
cause, without the queue itself becoming a memory hazard on large inputs.

## Decision

- `ErrorPolicy::DeadLetter` (the default) tags the record with
  `withDeadLetter($reason)` (adds the `dead-letter` tag once) and pushes it to
  a `DeadLetterQueue` created **per run**.
- The queue retains at most `deadLetterCapacity` records (default 10 000,
  `withDeadLetterCapacity()`); beyond that it counts without retaining.
  `PipelineResult::$deadLetterCount` is the **total**, `deadLetterRecords`
  the retained ones, and `deadLetterOverflow()` the difference.
- `groupByReason()` supports triage; reasons carry `[DF_51xx]` codes.
- Durable storage is out of scope for the queue: route dead letters to a
  sink instead (ADR-010).

## Alternatives Considered

### Unbounded in-memory list
Simple, but a systematic failure on a 50 M-row input would exhaust memory.

### Persist every dead letter to a file by default
Forces I/O configuration on every pipeline; BranchSink routing (ADR-010)
gives the same durability as an explicit, opt-in choice.

## Consequences

- Memory for failures is bounded and configurable; counts stay exact.
- 4.2.0 amendment: before 4.2.0 `count()` returned only retained records,
  contradicting this ADR, and one queue was shared by every run of a
  `BatchPipeline` instance; both were fixed and are covered by regression
  tests.

## References

- ADR-010 — dead-letter routing and poison records
- Apache Beam, "Dead-letter pattern"; Kafka Connect `errors.deadletterqueue.*`
