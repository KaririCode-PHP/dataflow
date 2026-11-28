# ADR-007: BranchSink and GroupByStage (V4.1)

**Status:** Accepted  
**Date:** 2026-03
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  

## Context

Two V4.1 additions: routing records to several sinks, and aggregation.

### BranchSink

#### Problem

Flow PHP has a native `WriteTo` router. KaririCode V4.0 had a single sink, forcing
callers to post-process the dead-letter queue manually to separate valid from invalid
records. This was a top-3 gap identified in the competitive analysis (G-02).

#### Decision

`BranchSink` implements `Sink` and internally holds a list of `(predicate, Sink)` pairs.
On each `write()` call, predicates are evaluated in order; the first match wins.

Built-in factories:
- `BranchSink::validInvalid($valid, $invalid)` — routes by `isDeadLetter()`
- `BranchSink::pairs([[$fn, $sink], ...])` — general predicate routing

If no predicate matches and no fallback is configured, `SinkException::writeFailed`
is thrown — fail-fast rather than silent data loss.

#### Alternative considered

A `RouterStage` that clones records to multiple branches — rejected because it
requires multiple `Sink` instances inside a `Stage`, violating the Stage contract.

### GroupByStage

#### Problem

Aggregation is the most common ETL terminal operation after Filter/Map. Without it,
callers must drain the pipeline to an `ArraySink` and iterate manually.

#### Decision

`GroupByStage` implements `BufferingStage` (ADR-009) and internally buffers all records.
It groups by one or more key fields, and applies `Aggregation` functions. It returns
aggregated `ImmutableRecord[]` via `finalize()`, called automatically by `BatchPipeline`
after source exhaustion when it detects the `BufferingStage` contract.

#### Aggregation contract

`Aggregation::accumulate(mixed $value)` + `result(): mixed` + `reset(): void` +
`outputField(): string`. Eight built-in implementations: Count, Sum, Avg, Min, Max,
First, Last, Collect. All are `final class` — extend via composition or add new
implementations directly.

#### Memory (superseded in 4.2.0)

`SortStage` and `GroupByStage` both buffer the full dataset. Both document this
prominently. For large datasets, callers should apply `FilterStage`/`LimitStage`
upstream, or use a database GROUP BY query instead of a pipeline.

## Decision

As described per component above.

## Alternatives Considered

Recorded per component above.

## Consequences

- 4.2.0: `validInvalid()` works end to end through `DeadLetterRoutingSink`
  (ADR-010); a sink shared by several routes is opened, flushed, closed and
  counted once; predicate errors raise SinkException.
- 4.2.0: GroupByStage streams (O(groups)); aggregation instances are
  prototypes cloned per group, so the caller's instances are never mutated.

## References

- ADR-009, ADR-010
- SQL hash aggregation; Spark `collect_list` null semantics
