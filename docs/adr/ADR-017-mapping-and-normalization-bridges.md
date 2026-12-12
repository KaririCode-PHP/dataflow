# ADR-017: Mapping and Normalization Bridges

**Status:** Accepted  
**Date:** 2026-10-02  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 5.1.0  
**Amends:** ADR-005, ADR-008

---

## Context

`MapperBridge` (4.0–5.0.1) promised "object hydration and extraction":
`map($array, $class)` for array payloads and `extract($object)` for
objects. Neither call exists in kariricode/mapper, so the bridge failed on
every record. A cross-check of the component records showed why the shape
was wrong, not only the calls:

| Source | What it says |
|--------|--------------|
| kariricode/mapper README | "Mapper: object ↔ object bridge with integrated rules", on the boundary Request DTO → Domain Entity → Response DTO; `AttributeMapper::map(object $source, string $targetClass): MappingResult` (mapped object in `target`) |
| kariricode/normalizer README | "Normalizer: object ↔ array bridge"; `AttributeNormalizer::denormalize(array $data, string $class): object` and `normalize(object $object): array` |
| Symfony ObjectMapper (7.3+) | `map(object $source, object\|string\|null $target = null): object`: the source is always an object |
| Spring Batch | a `FieldSetMapper` turns a read line into an object at the reader; an `ItemProcessor` transforms item to item between reading and writing |

DataFlow records are rows (arrays) from CSV, JSON, XML and HTTP sources.
Turning rows into objects is a boundary step; mapping objects to other
objects is a processing step. They belong to different components.

## Decision

- `MapperBridge` maps object → object: `map($payload, $targetClass)`. The
  result is the mapped object (Symfony) or a `MappingResult` whose
  `target` (4.x) or `getTarget()` (3.1) is unwrapped. The target class is
  required and must exist; array payloads follow the ErrorPolicy with a
  reason that names the fix.
- `ObjectNormalizerBridge` (new) owns the boundary: `hydrate($normalizer,
  $class)` calls `denormalize($row, $class)`; `extract($normalizer)` calls
  `normalize($object)`. Both shapes are shared by kariricode/normalizer's
  `AttributeNormalizer` and Symfony's normalizers.
- `NormalizerBridge` keeps the engine API (value rules on arrays).
- Tests run the full row → object → object → row flow against the real
  Symfony ObjectNormalizer and ObjectMapper (development dependencies), and
  the kariricode 3.1 and 4.x result shapes against faithful doubles.

A typical flow:

```php
use KaririCode\DataFlow\Source\CsvSource;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Sink\JsonSink;
use KaririCode\DataFlow\Integration\MapperBridge;
use KaririCode\DataFlow\Integration\ObjectNormalizerBridge;

DataFlow::pipeline()
    ->from(new CsvSource('customers.csv'))
    ->pipe(ObjectNormalizerBridge::hydrate($normalizer, CustomerRow::class))
    ->pipe(new MapperBridge($mapper, Customer::class))
    ->pipe(ObjectNormalizerBridge::extract($normalizer))
    ->into(new JsonSink('customers.jsonl'))
    ->run();
```

## Alternatives Considered

### Map arrays through `MapperEngine::map(array, array $fieldMappings)`
The engine is the mapper's internal layer; its field-mapping structure is
built by `AttributeMapper` from `#[Map]` attributes. Exposing it in
DataFlow's API would couple pipelines to an internal format, and the
engine returns arrays, so nothing would cross the object boundary.

### Cast rows with `(object) $row` before mapping
Symfony's ObjectMapper accepts `stdClass`, but kariricode's `AttributeMapper`
reads declared properties through `ReflectionClass`, which does not list
dynamic properties: the mapping would silently produce empty objects.

### Keep hydration inside MapperBridge
It would duplicate the normalizer's responsibility and keep the 5.0 shape
that matched no real component.

## Consequences

- Breaking in behaviour for code that relied on `MapperBridge` with arrays
  or without a target class; that code never worked against the real
  mapper. The constructor signature is unchanged.
- A row-to-entity flow takes three stages instead of one, each with one
  responsibility and its own failure reason.
- `composer.json` gains `symfony/object-mapper`, `symfony/serializer` and
  `symfony/property-access` as development dependencies only.

## References

- kariricode/mapper and kariricode/normalizer design records (README, SPEC-001)
- Symfony documentation, "Object Mapper" — https://symfony.com/doc/current/object_mapper.html
- Spring Batch reference, "FlatFileItemReader" (FieldSetMapper) and "Item processing"
- Evans, *Domain-Driven Design*, Anti-Corruption Layer; Martin, *Clean Architecture*, ch. 22
