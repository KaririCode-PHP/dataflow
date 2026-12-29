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

## Amendment — 8.2.0 (2026-12-28)

Four failures still passed without a report, against the first consequence
above. Since 8.2.0 each of them halts the run or is refused:

- `XmlSink` refuses a field name or a value with a character that XML 1.0
  excludes, or that is not UTF-8 (5135). 8.1.1 wrote a document that could not be
  read, or cut the text.
- In array mode, `JsonSource` refuses every object at the root (5121). 8.1.1 took
  an empty one, and one with the keys 0, 1 and so on, for arrays.
- `CsvSink` fails when a row fits on the disk only in part (5136), and takes the
  cut line out of the file. 8.1.1 counted such a row as written, and the run ended
  with success when it was the last one.
- A sink that left an existing file alone (`IgnoreIfExists`) is closed after
  `close()`, so that `write()` fails (5134). 8.1.1 dropped the record.

KaririCode Specification 4.11.0 §32.3 does not allow a minor version to narrow
what it accepts, and makes no exception for security. These are therefore
exceptions of this package, and the README names them under *Compatibility*. They
do not wait for 9.0, because until then a run could end with success although its
output was incomplete or could not be read. An application removes the characters
in a `MapStage`, and writes an array at the root of its JSON input.
