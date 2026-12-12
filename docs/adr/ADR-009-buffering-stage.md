# ADR-009: BufferingStage Contract for Finalize-After-Exhaustion Stages

**Status:** Accepted
**Date:** 2026-03-08
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.1.1

## Context

`GroupByStage` and `SortStage` buffer the entire dataset during `process()` and
produce their output only after the source cursor is exhausted. V4.1.0 had a
critical bug: `BatchPipeline` was unaware of this two-phase lifecycle. Buffered
records were either passed through unchanged (SortStage returned `Continue`
without sorting) or silently lost (GroupByStage returned `Continue` but never
called `finalize()`).

The root cause was the absence of a **contract** that the pipeline executor
could detect to trigger finalization.

## Decision

Introduce `Contract\BufferingStage extends Stage` with two additional methods:

```php
use KaririCode\DataFlow\Contract\Stage;

interface BufferingStage extends Stage
{
    /** @return DataRecord[] */
    public function finalize(): array;
    public function bufferSize(): int;
}
```

### Pipeline Executor Behaviour

During per-record processing, when `BatchPipeline` encounters a `BufferingStage`
in the stage chain, it:

1. Calls `process()` on all pending records (which buffers them and returns `Skip`).
2. Breaks out of the stage chain — records are NOT emitted to the sink during this phase.

After the source cursor is exhausted, `BatchPipeline::finalizeBufferingStages()`:

1. Iterates all stages; for each `BufferingStage`, calls `finalize()`.
2. Passes each finalized record through any remaining downstream stages.
3. Emits surviving records to the sink.

This handles chained buffering stages (e.g., GroupBy → Sort) by detecting
nested `BufferingStage` instances in the downstream chain and routing finalized
records into them for their own finalization cycle.

### Implementors

| Class | Behaviour |
|---|---|
| `GroupByStage` | Buffers all records; `finalize()` returns one record per group with aggregated payload |
| `SortStage` | Buffers all records; `finalize()` returns all records sorted by the configured field |

### process() Returns Skip

Both `GroupByStage::process()` and `SortStage::process()` now return
`StageResult::skip()` instead of `StageResult::continue()`. This prevents
raw unbuffered records from leaking to the sink during the buffering phase.

## Alternatives Considered

### A) Detect by `instanceof GroupByStage || instanceof SortStage`

Hard-codes specific classes in the executor. Violates OCP — adding a new
buffering stage (e.g., `WindowStage` in V4.2) would require modifying
`BatchPipeline`. Rejected.

### B) Marker annotation / attribute

Attributes are metadata, not contracts. The executor needs callable methods
(`finalize`, `bufferSize`), not just detection. Rejected.

### C) BufferingStage contract (chosen)

Clean LSP-compliant extension of `Stage`. Executor detects via `instanceof`.
New buffering stages (WindowStage, PartitionStage) can be added without
modifying the executor.

## Consequences

**Positive**
- GroupBy and Sort now actually work within pipelines (critical bug fix)
- Open for extension — any future buffering stage only needs `implements BufferingStage`
- `bufferSize()` enables progress monitoring of buffering stages

**Negative**
- Breaking change for consumers who called `SortStage::getSorted()` — renamed to `finalize()`
- Buffering stages must be the last stages in the chain or must be followed only by
  non-buffering stages that can process finalized records

## References

- ARFA 1.3 P2 (Reactive Flow Composition) — stage contracts as composable units
- Gang of Four — Template Method pattern (finalize as deferred execution hook)

## Amendment 4.2.0 (2026-09-29)

- Finalization also runs after an upstream `Stop` (previously
  `Limit → GroupBy` emitted nothing).
- `BufferingStage` extends `StatefulStage`; the executor resets buffers per run.
- GroupByStage aggregates incrementally with cloned accumulator prototypes:
  memory is O(groups), not O(records).
