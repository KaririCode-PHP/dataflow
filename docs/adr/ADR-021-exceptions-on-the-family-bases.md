# ADR-021: Failures on the kariricode/exception Bases, Codes in DfCode, Areas as Interfaces

**Status:** Accepted; amends ADR-018 (families, codes, kinds and messages stay); the classes and their factories amended by ADR-022 (one final class per failure, 8.0.0)  
**Date:** 2026-11-27  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow 6.0.0

---

## Context

ADR-018 built the failures in three levels: an abstract `DataFlowException`
(extends `\RuntimeException`), four abstract area classes
(`PipelineException`, `StageException`, `SourceException`,
`SinkException`) holding the code constants and every named factory, and
thirteen final leaves, one per kariricode/contract family an area uses.
`make()` added the `[DF_51xx]` prefix; `$kind` (ErrorKind) refined the
family.

kariricode/exception 2.0 now provides that machinery for every component:
abstract bases for the six families, each extending the matching SPL
exception and implementing its contract family; the `ErrorCode` interface
for a code enum; the `[PREFIX_code]` prefix, applied with control
characters escaped; and CODE-BLOCKS.md, the registry of record (Spec V4.3.3
§8.4), which lists 5100–5199 for kariricode/dataflow under the prefix DF,
status claimed. A class has one parent, and for the thirteen leaves that
parent has to be the family base.

## Decision

- `DfCode`, an int-backed enum implementing `ErrorCode`, holds the
  twenty-one codes with the same numbers: prefix DF, block 5100–5199, laid
  out as before (5100–5109 pipeline, 5110 halting stage failure,
  5111–5119 stages, 5120–5129 sources, 5130–5139 sinks). A code may still
  serve two factories of different families when they report the same
  operation (5111, 5130).
- The thirteen final classes extend the kariricode/exception base of their
  family, keep a private constructor, and own their named factories, which
  pass a `DfCode` case and an `ErrorKind`: `SourceNotFoundException::fileNotFound()`,
  `SinkConfigurationException::notOpen()`. `$kind` is a promoted readonly
  property.
- `DataFlowException` and the four areas become interfaces, so
  `catch (SourceException $e)` and `catch (DataFlowException $e)` keep
  working. `DataFlowException` extends the contract's `ExceptionInterface`
  and declares `public ErrorKind $kind { get; }`.
- The code constants are removed; `$e->errorCode` is the `DfCode` case and
  `getCode()` its integer. Messages keep their wording and their
  `[DF_51xx]` prefix, which the base now writes.
- `DfCode` is the one backed enum besides the pure ones E-003 asks for. The
  conformance suite checks that every failure is final, extends a family
  base and belongs to one area, that no failure type declares a constant,
  and that every factory returns the family of its kind;
  `CodeBlockRegistryTest` checks the table, the CODE-BLOCKS.md row and the
  layout. The row moves from claimed to released, in kariricode/exception,
  when 6.0.0 is tagged.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the abstract area classes between the bases and the leaves | a class has one parent, and it has to be the family base |
| Keep the factories on the areas as static methods of a holder class | callers would name a third type for every failure; the leaf already says the family |
| Keep the constants on the area interfaces | two places would define a code; `DfCode` is the registry's view of them |

## Consequences

### Positive

- One exception model across the components; edges and logs read the same
  `errorCode`, prefix and family everywhere.
- A factory can only build its own family: `SourceRuntimeException::fileNotFound()`
  no longer exists, where inheritance used to allow it.

### Negative

- `kariricode/exception` ^2.0.2 is a runtime dependency; it builds on
  kariricode/contract alone.
- `SourceException::fileNotFound()` and the other area-level calls become
  calls on the final class; `SourceException::FILE_NOT_FOUND` becomes
  `DfCode::SourceFileNotFound->value`.
- The SPL parent follows the family: the Configuration failures extend
  `\InvalidArgumentException` and the Validation ones `\DomainException`,
  both `\LogicException`s, where all extended `\RuntimeException`; NotFound
  (`\OutOfBoundsException`) and Protocol (`\UnexpectedValueException`) stay
  `\RuntimeException`s. Code that caught `\RuntimeException` around a
  pipeline catches `DataFlowException` instead.

## References

- KaririCode Spec V4.3.3 §8.1, §8.4, §10; errata E-003, E-047.
- kariricode/exception 2.0.2: `ErrorCode`, `ErrorCodeTable`, the family
  bases and CODE-BLOCKS.md (https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md).
- ADR-018, ADR-019; kariricode/observability ADR-021 and
  kariricode/authorization ADR-010 (the same move).
