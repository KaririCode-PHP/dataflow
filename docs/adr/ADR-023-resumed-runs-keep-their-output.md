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

- An internal contract, `CheckpointAwareSink`, lets a sink describe its output
  in `position()`. The executor saves that beside the index of the last
  record. In the next run `canResume()` compares it with what is there now.
- When the output is still there, the executor calls `resume()` instead of
  `open()` and skips the records. `CsvSink` and `JsonSink` then append in every
  `SaveMode`; `BranchSink` resumes each of its sinks; `ArraySink` keeps the
  records it holds.
- When it is not, the executor calls `restart()` and skips nothing. This is
  the case for another path, a file shorter than it was, and every `XmlSink`:
  a document cannot be continued. One such sink in a `BranchSink` decides for
  all, because the records to skip are the same for every sink.
- The position of a file is a hash of its path and its length. For CSV without
  a header row it also holds the columns, which the file does not state.
- A checkpoint with index -1 is saved when a run opens its output. The next run
  then knows that a partial file is its own, and `restart()` replaces it, also
  with `IgnoreIfExists` and `ErrorIfExists`. With `Append`, what is there stays.
- `CsvSink` and `JsonSink` write whole lines or none: after a short write they
  cut the file back to its length before it. `resume()` removes a line that a
  killed process left cut, and looks for it only after the saved length.
- No checkpoint is saved while a sink ignores its records
  (`IgnoreIfExists` on a file that was already there). The next run starts
  from the beginning and ignores that file again.
- A sink of the application is opened with `open()`, as before.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Refuse every `SaveMode` but `Append` | a run from the beginning would then add its rows to the file of the last complete run |
| A parameter on `Sink::open()` | it changes a public contract that applications implement |
| Refuse a checkpoint with an `XmlSink` when the pipeline is built | it works in 8.1 as long as no run crashes; a minor release cannot take it away |
| Cut the end of the XML document and go on | a crash can leave the document cut inside a record, and finding the last whole one means reading it all |
| Cut the file back to the saved length on every resume | with `Append`, another run may have added its rows after it |

## Consequences

### Positive

- The default configuration no longer loses rows. Delivery stays
  at-least-once: records after the last checkpoint can appear twice.

### Negative

- A checkpoint saves no work for a pipeline with an `XmlSink`: after a crash it
  starts again. Write CSV or JSON Lines first when that matters.
- The checkpoint does not notice a changed source, changed stages or a file
  replaced by a longer one.
- When one sink of a `BranchSink` ignores its file, the whole run has no
  checkpoint, and an appending sink beside it can repeat more rows.

## References

- ADR-011 — checkpoints
- ADR-022 — one named constructor per rule

## Amendment — 8.2.0 (2026-12-28)

This decision changes, within a major version, what a run gives after one that
stopped. In 8.1.1 only `Append` to the same file kept both parts. An application
that joins the two parts itself takes the new file as it is. When the run starts
from the beginning, its stages see the first records again.

It is an exception of this package to the promise of KaririCode Specification
4.11.0 §32.3, to correct a wrong result, and the README names it under
*Compatibility*. It does not wait for 9.0, because until then the default
configuration lost records and the run ended with success.

## Amendment — 8.3.0 (2027-01-01)

- One sink of a `BranchSink` that ignores its file no longer keeps the run from
  having a checkpoint. `BranchSink` saves the mark `['ignored' => true]` for it, beside
  the positions of the others. The run resumes when that sink would ignore its records
  again; when its file is gone, the run starts from the beginning. Without the mark, a
  sink with `Append` beside it got its rows twice.
- `CsvRowEnds` finds the cut row of a dialect with an escape character. `fputcsv()`
  closes a cell without looking at the character before, so `\"` ends the cell or is a
  part of it. Counting it as a part, `resume()` could leave a cut row in the file, and the
  next row was joined to it.
- `Append` writes a line feed first when the file does not end with one. The first row
  was joined to the last line of the file.
