# ADR-006: Schema Validation Architecture (V4.1)

**Status:** Accepted  
**Date:** 2026-03  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**ARFA Alignment:** P1 (Immutable State Transformation); P3 is not claimed at L1 (ADR-013)

## Context

DataFlow V4.0 had no built-in type coercion or schema enforcement. Pipeline stages
received raw source data (often string-typed from CSV/HTTP) and had to handle type
conversion inline — violating SRP and forcing every stage author to write defensive
code for string-to-int coercion, null handling, and required-field checks.

## Decision

Introduce `PipelineSchema` as an **implicit pre-stage gate** attached to
`PipelineDefinition`. The schema runs before the first user-defined stage, not as
an explicit stage in the chain.

### Design choices

| Option | Verdict |
|--------|---------|
| Schema as explicit Stage | Rejected — forces every pipeline to manually pipe it; violates DX principle |
| Schema as BatchPipeline hook (selected) | Accepted — transparent, zero-change for existing pipelines |
| Schema enforced at source level | Rejected — sources are agnostic to domain types |

### Coercion strategy

1. **Strict mode** (`$schema->strict()`): no coercion — type mismatch → violation
2. **Coercive mode** (default): attempt type coercion from string to native type
   before producing a violation. Coercion failures produce `SchemaViolation::coercionFailed`.
3. Violations are dispatched via the existing `ErrorPolicy` (Fail / Skip / DeadLetter).

## Alternatives Considered

### Delegate to kariricode/validator

PipelineSchema is intentionally minimal and zero-dependency. It handles structural
type coercion (string→int, string→bool, string→DateTime), not business rules.
Business validation belongs in `ValidatorBridge` downstream.

## Consequences

- `PipelineDefinition` gains `?PipelineSchema $schema` (nullable, backward compatible).
- `BatchPipeline::applySchema()` is invoked per source record, before stages.
- Existing pipelines without `withSchema()` are unaffected (zero cost path).
- `PipelineBuilder::withSchema()` and `PipelineRunnerProxy::withSchema()` expose it fluently.

## Amendment 4.2.0 (2026-09-29)

- `apply()` returns the `SchemaResult` value object instead of an
  `array{record, violations}` (Spec V4.0 forbids polymorphic array returns).
- Coercion fixes verified at runtime: date formats use `!` (no current-time
  leakage) and impossible dates are rejected; integers reject `--5` and
  overflow; booleans are case-insensitive; String coercion never throws;
  non-array payloads are violations; defaults are validated at definition
  time (DF_5104).

## References

- ADR-001, ADR-010
- PHP manual: DateTimeImmutable::createFromFormat() (`!`, getLastErrors())

## Amendment 5.0.0 (2026-10-01)

`column()` declares required columns and `optional()` optional ones; a
column's presence is a `Presence` value, so "required with a default"
can no longer be expressed. Violation messages name the field and the
rule, never the value (Spec V4.3.3 E-047).

## Amendment 8.2.0 (2026-12-28)

`strict()` applies to the defaults as well when it is called after them. A record
without the field `n` breaks the schema
`optional('n', SchemaType::Integer, default: '7')->strict()`, and the
`ErrorPolicy` decides. In 8.1.1 the record passed, with a `SchemaViolation` object
as the value of `n`. A default given after `strict()` was already refused when the
schema is defined (DF_5104).

It is an exception of this package to the promise of KaririCode Specification
4.11.0 §32.3, to correct a wrong result, and the README names it under
*Compatibility*. It does not wait for 9.0, because until then the output held an
object in place of a value. An application gives a default the type of its column.
