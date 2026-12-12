# ADR-001: Immutable DataRecord as Pipeline Unit

**Status:** Accepted  
**Date:** 2025-11-01  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.0

---

## Context

A data pipeline processes records produced by a source, transforms them through a sequence of stages, and writes surviving records to a sink. The fundamental design question is the mutability model of the record as it passes through stages.

### Prior Art

- Apache Beam: `PCollection` is immutable; transforms produce new collections
- RxJava: stream items are immutable; operators produce new observables
- Kafka Streams: records are immutable; processors produce new records
- PHP pipelines (league/pipeline, PHP League): pass objects by reference; mutation is implicit

### Forces

1. **Correctness:** Mutable records create aliasing bugs when multiple stages hold references.
2. **Testability:** Immutable records make stage tests trivially pure (input → output).
3. **Observability:** TapStage can safely inspect records without risk of interference.
4. **Memory:** Each `withPayload()` call allocates a new object; for 10M record pipelines this is measurable.
5. **Simplicity:** PHP does not have structural sharing; copying arrays is O(n).

---

## Decision

DataRecord is modelled as a PHP 8.4 `readonly` class (`ImmutableRecord`). All mutation methods (`withPayload`, `withTag`, `withDeadLetter`) return new instances. The original record is never modified.

```php
use KaririCode\DataFlow\Contract\DataRecord;

final readonly class ImmutableRecord implements DataRecord
{
    public function withPayload(mixed $payload): static
    {
        return new self($this->index, $payload, $this->tags, $this->deadLetter, $this->deadLetterReason);
    }
}
```

The `readonly` modifier provides a compile-time guarantee that property assignments after construction are illegal; no runtime enforcement is needed.

---

## Alternatives Considered

### Mutable record with clone-on-write
Requires discipline from stage authors; not enforceable at the API level. Rejected.

### DTO classes per pipeline
Forces users to define a class per pipeline shape. Too much boilerplate. Rejected.

### Array payload with mutable wrapper
Loses type-system benefits and IntelliSense support. Rejected.

---

## Consequences

**Positive**
- Stage implementations are pure functions: `DataRecord → StageResult`
- TapStage is safe by construction
- Testing: `$result->record->payload()` is the complete story
- PHP 8.4 `readonly` enforces the contract at compile time

**Negative**
- Memory allocation per transformation: benchmarked at ~40 ns/allocation on PHP 8.4
- For pipelines processing >50M records, consider the `NullSink` + aggregate pattern

---

## References

- ARFA 1.3 §P1: Immutable State Transformation
- PHP 8.4 readonly classes: https://www.php.net/manual/en/language.oop5.properties.php#language.oop5.properties.readonly-properties
