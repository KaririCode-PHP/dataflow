# ADR-010: Uniform Failure Routing, Dead-Letter Sinks and Poison Records

**Status:** Accepted  
**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.2

---

## Context

The runtime review of 4.1.x found that failures escaped the ErrorPolicy in
several ways: only `StageException` was caught, so a `RuntimeException`
from any closure aborted the run even under `DeadLetter`; FlatMap failures
were silently lost; stage-level `Fail` (ValidateStage and bridges) was
overridden by the pipeline policy; `BranchSink::validInvalid()` never
received dead letters because they only went to the in-memory queue; and
malformed input (bad JSON line, CSV row with the wrong width) was either
dropped, truncated or passed on as garbage.

## Decision

1. **Uniform capture.** The executor runs every stage call inside a
   wrapper that converts any foreign `Throwable` into
   `StageException::processingFailed` (DF_5111) *inside* the retried call,
   so `RetryStrategy` and `ErrorPolicy` see one type. `DataFlowException`
   subclasses pass through unchanged.
2. **Halting is explicit.** `PipelineException` always halts: it is never
   retried nor routed. Stage- and bridge-level `Fail` throw
   `PipelineException::stageFailed` (DF_5110), so the most specific policy
   wins.
3. **Dead-letter routing.** Sinks implementing `DeadLetterRoutingSink`
   with `routesDeadLetters() === true` also receive dead-lettered records
   (Beam dead-letter output / Kafka Connect DLQ topic).
   `BranchSink::validInvalid()` opts in; `pairs()` opts in explicitly. Such
   writes are not counted in `writtenCount`.
4. **Poison records.** A source that meets malformed input emits the raw
   data as an already dead-lettered record; the executor routes it by
   policy without running stages (`Fail` → `PipelineException::recordRejected`,
   DF_5106).

## Alternatives Considered

### Pipeline-level `deadLetterInto(Sink)`
Kafka-Connect-like and composable, but it would leave the documented
`BranchSink::validInvalid()` broken or duplicated; a capability contract
keeps one mechanism and follows the existing ExpandingStage/BufferingStage
idiom.

### Let sources throw on malformed records
Aborts a 10 M-row import on one bad line and loses the raw evidence.

## Consequences

- Every failure is either routed by policy or halts loudly; none is lost.
- Behaviour change: FlatMap failures, foreign exceptions and malformed
  source records now appear in the DLQ; ValidateStage `Fail` now halts.

## References

- ADR-003, ADR-004, ADR-008
- Apache Beam programming guide, "Dead letter queues"
- Kafka Connect `errors.tolerance` / `errors.deadletterqueue.topic.name`
