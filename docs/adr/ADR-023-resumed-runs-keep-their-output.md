# ADR-023: A Resumed Run Keeps the Output of the Earlier Run

**Status:** Accepted; amends ADR-011 (checkpoints)  
**Date:** 2026-12-28  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow

---

## Context

A checkpoint makes the next run skip the records up to the saved index. The
executor opened the sink of that run like any other, so its `SaveMode`
decided what happened to the rows of the skipped records:

- `Overwrite`, the default, emptied the file and those rows were lost;
- `IgnoreIfExists` found the file of the first run and dropped every
  remaining record, and the run still ended with success;
- `ErrorIfExists` found the same file and refused every resumed run;
- `XmlSink` started a new document, because one cannot append to XML.

Only `Append` worked, and nothing asked for it.

## Decision

- An internal contract, `CheckpointAwareSink`, adds `resume()` and
  `canResume()` to a sink. The executor calls `resume()` instead of `open()`
  when it skips records.
- `CsvSink` and `JsonSink` append on `resume()` in every `SaveMode`: a
  checkpoint exists only after a run wrote to the file, so the file is that
  run's own. `BranchSink` resumes each of its sinks.
- No checkpoint is saved while a sink ignores its records
  (`IgnoreIfExists` on a file that was already there). The next run starts
  from the beginning and ignores that file again. This keeps the statement
  above true.
- `XmlSink` cannot resume, so a pipeline with a checkpoint refuses it when it
  is built (DF_5104), directly or in a `BranchSink`, as it already refuses
  GroupBy and Sort.
- A sink of the application is opened with `open()`, as before.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Refuse every `SaveMode` but `Append` | a run from the beginning would then add its rows to the file of the last complete run |
| A parameter on `Sink::open()` | it changes a public contract that applications implement |
| Refuse `XmlSink` only when a run resumes | the pipeline would work until its first crash and then never finish |
| Cut the end of the XML document and go on | a crash can leave the document cut inside a record, and finding the last whole one means reading it all |

## Consequences

### Positive

- The default configuration no longer loses rows. Delivery stays
  at-least-once: records after the last checkpoint can appear twice.

### Negative

- A pipeline that pairs a checkpoint with an `XmlSink` no longer builds:
  write CSV or JSON Lines, or remove the checkpoint.
- When one sink of a `BranchSink` ignores its file, the whole run has no
  checkpoint, and an appending sink beside it can repeat more rows.

## References

- ADR-011 — checkpoints
- ADR-022 — one named constructor per rule
