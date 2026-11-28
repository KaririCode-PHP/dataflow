# ADR-011: Run Lifecycle: Stateful Stages, Checkpoints and Observers

**Status:** Accepted  
**Date:** 2026-09-29  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.2

---

## Context

Stage instances live in a `PipelineDefinition` that long-running workers
execute repeatedly, yet LimitStage, DeduplicateStage and buffering stages
kept state across runs (the second run of a Limit(100) produced nothing).
`Checkpoint` existed but nothing wired it into execution, so "resumable
pipelines" was an unfulfilled claim, and lifecycle events were emitted only
if the caller invoked bridge methods by hand.

## Decision

- **StatefulStage** (`reset()`): the executor resets every stateful stage
  before each run; `BufferingStage` extends it; decorating bridges forward
  `reset()` to a stateful inner stage.
- **Checkpoint** (`withCheckpoint()`): source records with
  `index <= resumeFrom()` are skipped; after every `batchSize` records —
  when every mode has flushed the sink — the last source index is saved
  (atomic write + rename); a successful run clears it. Delivery is
  at-least-once. Combining a checkpoint with a BufferingStage is rejected at
  build time (DF_5104): a resumed run would aggregate a partial dataset.
- **PipelineObserver** (`observedBy()`): `onStart`, `onComplete`,
  `onFailure(lastProcessedIndex)`, fail-open. `EventDispatcherObserver`
  emits the PSR-14 lifecycle events.
- `run()` is not re-entrant (DF_5103).

## Alternatives Considered

### Recreate stages per run through factories
Cleaner isolation, but it would change every public constructor; `reset()`
keeps the API.

### Exactly-once checkpoints
Requires transactional sinks; out of scope for file sinks in Level 1.

## Consequences

- Repeated runs of one definition are deterministic.
- Crash recovery re-emits at most one batch per failure.
- Sources must yield stable indices across runs (all built-in sources do;
  MergeSource re-indexes sequentially).

## References

- ADR-009 — buffering stages
- Apache Flink / Kafka consumer offset commit semantics (at-least-once)
