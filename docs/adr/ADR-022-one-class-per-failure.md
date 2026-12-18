# ADR-022: One Final Class per Failure, One Named Constructor per Rule

**Status:** Accepted; amends ADR-021 (families, areas, kinds and the code block stay)  
**Date:** 2026-12-17  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 8.0.0

---

## Context

ADR-021 left thirteen final classes, one per area and family, whose named
factories took text: `invalidConfiguration($name, $detail)`,
`recordInvalid($stage, $index, $reason)`, `readFailed($source, $detail)`,
`ioFailed($sink, $detail)`. About a hundred call sites wrote that text,
and some of it was not DataFlow's: the message of a dependency
(`$e->getMessage()` of a JSON, libxml or cURL error), what a validator
reported, the key of a rate limiter, a URL, or the columns of a CSV
header. Two codes served two families (5111 and 5130), and every file I/O
failure of a sink reported 5131, the code of a failed flush.

KaririCode Specification 4.8.1 §8.4 asks for one final class per failure
whose private constructor fixes its code (E-073), one named constructor per
rule and no parameter that carries the text of the message (E-074), and
messages that never repeat a rejected value or a driver's message (E-047).
kariricode/exception 2.0.6 reports the line that called a named
constructor when that constructor runs `new self` itself.

## Decision

- Each `DfCode` case has one final class: twenty-four classes, three of
  them on new codes. An invalid record moves from 5111 to 5113
  (`InvalidRecordException`), a record a sink cannot write from 5130 to
  5135 (`UnwritableRecordException`), and a file a sink cannot create,
  write or finish from 5131 to 5136 (`SinkIoFailedException`).
- The classes with one rule are named by the failure
  (`MissingSourceException`, `CheckpointFailedException`,
  `SourceFileNotFoundException`); the classes with many rules keep the
  name of their area and family (`StageConfigurationException`) or name
  the failure (`SourceReadFailedException`), and each rule has a named
  constructor in a fixed text: `limitBelowOne()`, `afterRow()`,
  `statusNotOk()`, `shortWrite()`. A named constructor runs `new self`
  itself, so the failure points at the line that called it.
- What varies is typed data on the failure, written once in the named
  constructor through `public private(set)` properties: `$stageName`,
  `$recordIndex`, `$violations`, `$fields`, `$position`, `$status`,
  `$curlError`, `$waitedSeconds`, `$returnedType`, … A refused value keeps
  only its type (`get_debug_type()`).
- A dependency's failure stays the previous exception; no message repeats
  its text. Messages quote identifiers with the base's `quote()`; a URL,
  a limiter key and the columns of a record are never part of one.
- `$kind` is a property each class fixes (`public private(set) ErrorKind
  $kind`), so `DataFlowException::$kind` keeps its contract.
- `FailureDetail::of()` (internal) writes the text a record carries into
  the dead-letter queue or a skip, and the text `LoggingBridge` logs with
  `exposeExceptionMessages: true`: the message, then the violations of an
  invalid record or the message of the failure behind it. Triage keeps
  what the message leaves out, beside the payload that is already there.
- `PolicyRouter::invalid()` takes the `InvalidRecordException` the bridge
  built for the rule its record broke, instead of a reason string.
- `StageFailedException` (5110) implements `PipelineException`: the halt
  is a failure of the pipeline, as before.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep `invalidConfiguration($name, $detail)` with a fixed list of `$detail` texts | the caller still writes the text, and the shape test cannot tell a rule from free text |
| One class per rule (a hundred classes) | the code names the failure; rules of one failure share its code, its data and its catch |
| Keep the dependency's message in the message, redacted | redaction cannot know what a dependency writes; the previous exception keeps it whole |
| Keep 5111 and 5130 for two families | a class fixes its code, and one code cannot name two classes |

## Consequences

### Positive

- `catch (InvalidRecordException $e)` and `$e->violations` replace parsing
  `[DF_5111] Stage 'x' rejected record #4: email: required`.
- No message of DataFlow carries data from a record, a dependency or a
  URL, so logs that keep only messages keep none of it (E-047, A09:2025).
- A code names one class, one family and one kind.

### Negative

- Every factory of 7.x changes name or class; the README maps each one.
- Three codes move; a monitor that counts 5111, 5130 or 5131 for those
  failures moves to 5113, 5135 or 5136.
- A message no longer says why a dependency failed; read `getPrevious()`,
  the dead-letter reason, or the log with messages exposed.

## References

- KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074.
- kariricode/exception 2.0.6: named constructors report their caller.
- ADR-018, ADR-019, ADR-021.
