# SPEC-001: KaririCode\DataFlow 8

**Status:** Accepted
**Version:** the 8.x releases (revised 2026-12-28; first written for 6.0.0)
**Conformance:** ARFA 1.3 **level 1 (Core)** · KaririCode Specification 4.11.1 · OWASP ASVS 5.0 L2
**Error codes:** 5100-5199, prefix DF (`DfCode`)
**Runtime dependencies:** `kariricode/contract ^2.13`, `psr/log ^3.0`, `psr/event-dispatcher ^1.0`, `psr/simple-cache ^3.0` (interfaces only) and `kariricode/exception ^3.0` (the family bases; it builds on the contract alone, ADR-021)

---

## 1. Overview

DataFlow is a synchronous ETL/streaming pipeline library for PHP 8.4+. A
pipeline binds one **Source**, an ordered list of **Stages** and one
**Sink**; records flow as immutable `DataRecord` values. It needs
`kariricode/exception`, which holds the bases of its failures, and packages
with interfaces only: `kariricode/contract` and three PSR packages. Coupling
to other KaririCode components (rate limiter, circuit breaker, retry) goes
through the ports of the contract, as Spec V4.3 requires.

### 1.1 Conformance level

Specification 4.11.1 §4 defines level 1, **Core** (P1, P4, P5 and synchronous
pipelines from P2, under PHP-FPM or CLI), and level 2, **Reactive** (asynchronous
pipelines with non-blocking I/O). DataFlow blocks on file and cURL I/O, so it
declares level 1 in `composer.json` (`extra.kariricode`: ARFA 1.3 level 1, ASVS
5.0 level 2). P3 (adaptive rules) is recommended at level 1, not required, and is
not claimed (ADR-013).

### 1.2 ARFA principles applied

| Principle | Where |
|-----------|-------|
| P1 Immutable State Transformation | `ImmutableRecord`, readonly value objects and settings, clone-based builder, immutable fluent proxy |
| P2 Reactive Flow Composition (Result-carrier form, allowed at L1) | `StageResult` carried through the stage chain; capability contracts (Expanding, Buffering, Stateful, RunAware, DeadLetterRouting) |
| P4 Protocol Agnosticism | Source/Sink contracts; CSV, JSON, XML and HTTP adapters; resilience through `kariricode/contract` ports |
| P5 Continuous Observability | one W3C trace id per run on the result, events, observers and logs; PSR-3, PSR-14 and meter bridges; redaction by default |

P5 names four signals. Logs, metrics and traces are covered above; the
fourth, continuous profiles, comes from a process-level profiler, not from
a library. DataFlow contributes per-stage timings correlated by the trace
id (ADR-015).

## 2. Architecture

```
            ┌──────────── per source record ─────────────┐
Source ──► poison? ──► Schema ──► Stage 1 … Stage n ──► Sink
   │          │           │          │    │      │         ▲
   │          └── ErrorPolicy ◄──────┘    │      │         │ dead letters when the
   │              (Fail │ Skip │ DeadLetter ─► DLQ ─────────┘ sink routes them
   │                                      │      │
   │                    ExpandingStage (1→N)   BufferingStage (absorbs)
   └── checkpoint skip                                 │
                                   after the loop: finalize() → remaining stages
```

Every run gets a `RunContext` (trace id, definition, start time) before the
source opens; observers, `RunAware` stages and every event receive it.

## 3. Contracts

| Contract | Role |
|----------|------|
| `Source` | `open()`, lazy `cursor()` with stable indices, `count(): ?int`, `close()` |
| `Stage` | `process(DataRecord): StageResult`, `name()` |
| `ExpandingStage` | `expand(DataRecord): list<DataRecord>` (1→N) |
| `StatefulStage` | `reset()`, called by the executor before every run |
| `BufferingStage` | extends StatefulStage; `finalize()`, `bufferSize()` |
| `RunAware` | `beginRun(RunContext)`, called before the first record of every run |
| `Sink` | `open()`, `write()`, `flush()`, idempotent `close()`, `writtenCount()` |
| `DeadLetterRoutingSink` | `routesDeadLetters(): bool`; receives dead letters too |
| `CheckpointAwareSink` (internal) | `position(): ?array`, `canResume(array): bool`, `resume(array)`, `restart(array)`; a sink that knows after a crash whether its output can be continued |
| `PipelineObserver` | `onStart(RunContext)`, `onComplete(RunContext, PipelineResult)`, `onFailure(RunContext, Throwable, int)`; fail-open |
| `Aggregation` | prototype accumulator: `accumulate()`, `result()`, `reset()`, `outputField()`, `sourceField()` |
| `DataRecord` | `index()`, `payload()`, `tags(): list<string>`, `isDeadLetter()`, `with*()` |
| `Pipeline` | `run(): PipelineResult`, `definition()`, `isRunning()` |

## 4. Value objects and settings

- **ImmutableRecord** `(index, payload, tags, ?deadLetterReason)`: the
  dead-letter state is derived from the reason, so a dead letter without a
  reason cannot exist; tags are a set.
- **StageResult**: `continue|skip|deadLetter|stop`; an empty reason is
  stored as null.
- **PipelineDefinition** `(source, stages, sink, PipelineSettings)`:
  validates the stage list and refuses a checkpoint together with a
  BufferingStage (DF_5104); `name()` reads the instrumentation name.
- **PipelineResult** `(TraceId, RecordCounts, elapsedSeconds, RunOutcome)`:
  the public read API (`processedCount`, `writtenCount`, `skippedCount`,
  `deadLetterCount`, `deadLetterRecords`, `stoppedReason`,
  `resumedFromIndex`) is unchanged from 4.x; `summary()` starts with the
  trace id.

| Settings object | Fields | Guards |
|-----------------|--------|--------|
| `PipelineSettings` | `ExecutionPolicy`, `RecoveryPolicy`, `Instrumentation`, `?PipelineSchema` | — |
| `ExecutionPolicy` | mode, batchSize, errorPolicy, flushIntervalMs | batchSize ≥ 1 (DF_5102); flushIntervalMs ≥ 1 (DF_5104) |
| `RecoveryPolicy` | `?RetryPolicy` (contract), deadLetterCapacity, `?Checkpoint` | capacity ≥ 0 (DF_5104) |
| `Instrumentation` | name, observers, progress callback, `?TraceId` | observers are `PipelineObserver` (DF_5104) |
| `TraceId` | W3C trace-id | 32 lowercase hex, not all zeros (DF_5104) |
| `RunContext` | TraceId, definition, startedAt | created per run |

| Counter | Meaning |
|---------|---------|
| `processedCount` | source records consumed in this run (checkpoint-skipped excluded; schema/poison rejects included) |
| `writtenCount` | records emitted by the main path (FlatMap may exceed, Filter/GroupBy may reduce) |
| `skippedCount` | Skip outcomes and Skip-policy failures |
| `deadLetterCount` | all dead letters, including those beyond the queue capacity |

`successRate()` = `1 − deadLetterCount / processedCount` (filtering and
aggregation are not failures); `deadLetterOverflow()` = total − retained.

## 5. Execution model (BatchPipeline)

1. Reject a re-entrant `run()` (DF_5103; `isRunning()` is the query).
   Create the RunContext (the definition's trace id, or a fresh one), a
   fresh dead-letter queue; `reset()` every StatefulStage and
   `beginRun()` every RunAware stage; notify observers.
2. Open source and sink (tracked so that failures close only what opened).
   After an unfinished run, a CheckpointAwareSink gets `resume()`, which
   appends, when `canResume()` accepts the position in the checkpoint;
   otherwise it gets `restart()` and no record is skipped (ADR-023). The
   checkpoint is saved with index -1 before the first record.
3. For each source record with `index > checkpoint`: a dead-lettered
   (poison) record or a schema violation is routed by the ErrorPolicy;
   otherwise the record runs through the stages.
4. **Stop**: the record returning Stop is dropped; records admitted earlier
   in the same batch continue through the remaining stages; the source is
   no longer consumed.
5. **Finalization** runs for every BufferingStage in order, also after an
   upstream Stop; each finalized record runs through the stages after it.
6. Close source and sink (the sink's final flush failure fails the run);
   clear the checkpoint; build the result; notify observers.

### 5.1 Failure routing and retries (ADR-010, ADR-014)

| Raised inside a stage | Result |
|-----------------------|--------|
| `StageException` | RetryPolicy, then the pipeline ErrorPolicy |
| any other `Throwable` | wrapped as DF_5111, then as above |
| `PipelineException` | halts the run (never retried, never routed) |
| source / sink exceptions | abort the run |

Retries follow `RetryPolicy` of `kariricode/contract`: `shouldRetry($error,
$attempt)` decides, `delayMilliseconds($error, $attempt)` sizes the wait,
and the **executor** waits. `$attempt` counts the calls already made, all
failed. The policy receives the **original cause** (DataFlow's wrapper is
unwrapped), so it can classify by the error's own type and honour a
circuit breaker's `retryAfterSeconds` hint.

## 6. Execution modes

| Mode | Sink flush |
|------|-----------|
| Batch (default) | every `batchSize` source records, and on close |
| Stream | after every write |
| MicroBatch | every `batchSize` records **or** every `flushIntervalMs` (default 1000 ms), whichever comes first |

## 7. Error policies

| Policy | Record-level failure |
|--------|---------------------|
| DeadLetter (default) | tag, push to the DLQ, write to a routing sink if configured |
| Skip | drop, count in `skippedCount` |
| Fail | halt with DF_5110 (stage) or DF_5106 (poison/schema) |

Stage- and bridge-level policies (ValidateStage, rule-engine bridges) take
precedence; their `Fail` halts through DF_5110.

## 8. Schema

`PipelineSchema::apply()` returns `SchemaResult` (`record`, `violations`,
`isValid()`, `reason()`); invalid records keep their original payload.
`column(name, type, nullable)` declares a required column;
`optional(name, type, default, nullable)` an optional one. A column's
presence is a `Presence` value, so "required with a default" cannot be
expressed; defaults are type-checked when declared (DF_5104).

| Type | Coercion |
|------|----------|
| Integer | trimmed `[+-]?digits`, leading zeros allowed; integral floats; overflow is a violation |
| Float | ints and trimmed numeric strings |
| Boolean | case-insensitive `1/true/yes/on`, `0/false/no/off`; ints 1/0 |
| String | int, float, bool (`true`/`false`), Stringable, BackedEnum, DateTimeInterface (ATOM); arrays/objects are violations |
| DateTime | DateTimeInterface, int epoch (UTC), `Y-m-d\TH:i:sP` (Z allowed), `Y-m-d\TH:i:s.uP`, `Y-m-d\TH:i:s`, `Y-m-d H:i:s`, `Y-m-d`; unspecified fields zeroed; impossible dates rejected |
| Any | no check |

`strict()` type-checks without coercion; `stripUnknownFields()` drops
undeclared fields; a non-array payload is a violation. Violation
factories: `missing`, `nonNullable`, `typeMismatch`, `coercionFailed`,
`notAnArray`. Messages name the field and the rule, never the value
(E-047).

## 9. Stages

| Stage | Behaviour | State / memory |
|-------|-----------|----------------|
| Filter, Map, Enrich, Tap | callable per payload/record | stateless |
| Validate | bool/string/array result contract; own policy | stateless |
| Select | declared field order (SQL SELECT) | stateless |
| Drop, Rename | Rename collision → StageException | stateless |
| FlatMap | ExpandingStage; non-iterable → StageException; `process()` refuses | stateless |
| Limit | Stop after N | Stateful |
| Deduplicate | serialize-based type-aware fingerprints; capacity with `isSaturated()` | Stateful, O(distinct) |
| GroupBy | streaming hash aggregation, prototypes cloned per group | Buffering, O(groups) |
| Sort | stable; numbers/numeric strings numeric, other strings byte-wise, nulls last | Buffering, O(N) |

## 10. Aggregations

Count (records), Sum (empty → 0), Avg (empty → null), Min, Max, First,
Last, Collect/Collect::uniqueOf. Nulls and missing fields are ignored by
Sum, Avg, Min, Max and Collect (SQL / Spark `collect_list` semantics).

## 11. Sources

| Source | Memory | Notes |
|--------|--------|-------|
| ArraySource | O(N) (caller's array) | sequential indices for any keys |
| GeneratorSource | O(1) | factory called for every cursor; any iterable |
| CsvSource `(path, CsvDialect, skipRows)` | O(1) | RFC 4180 (escape ''), BOM stripped, blank lines skipped, width mismatch → poison record, duplicate headers → DF_5121 |
| JsonSource (JSONL) | O(1) | invalid line → poison record; BOM ignored |
| JsonSource (array mode) | O(file) | root must be a JSON list |
| XmlSource | O(record) | `LIBXML_NONET`, external entities never expanded (tested); malformed XML → DF_5121 |
| HttpSource `(url, extractor, HttpPagination, HttpOptions)` | O(page) | http/https only; ≤ 5 redirects, none with an allowlist, and no `Authorization` or `Cookie` header for another scheme, host or port; status ≥ 300, invalid JSON, a non-advancing page or a repeated cursor → DF_5125 (Protocol); no URL in an error message |
| MergeSource | O(1) | sequential re-index, `source:<name>` tag |
| CachedSource | O(N) on miss | key isolates source configuration; closures need an explicit key; replays dead-letter state |

`HttpOptions(timeoutSeconds, headers, allowedHosts)` refuses header names
or values containing CR or LF (header injection) and, with `allowedHosts`
set, refuses unlisted hosts before any request (SSRF, ASVS 5.0 V1).

## 12. Sinks

| Sink | Notes |
|------|-------|
| CsvSink `(path, SaveMode, CsvDialect, escapeFormulas)` | DictWriter semantics: columns fixed by the first record or the existing header (Append); missing → '', extra → DF_5135; RFC 4180; optional formula neutralisation (OWASP CSV Injection) |
| JsonSink | JSON Lines; DateTime → ISO-8601; short writes → DF_5136, as in CsvSink, and the cut line is removed |
| XmlSink `(path, XmlLayout, SaveMode)` | inverse of XmlSource (`@attr`, `#text`, repeated elements); invalid names → `<item key="…">`; a character outside XML 1.0 or not UTF-8 → DF_5135; atomic records; Append rejected |
| BranchSink | first matching route; shared sinks handled once; `validInvalid()` routes dead letters |
| ArraySink / NullSink | testing / profiling; `close()` performs the final flush |

File sinks expose `isOpen()`; `write()` before `open()` raises DF_5134
(StateGuard). With `escapeFormulas`, a non-numeric cell starting with
`= + - @`, tab, CR or NUL gets a leading single quote; it is off by
default because it changes data. `ValueFormatter` renders values for text
sinks and raises DF_5133 for anything without a textual form. Every file
sink supports Overwrite (default), IgnoreIfExists and ErrorIfExists; CSV
and JSON also support Append. In a run that resumes from a checkpoint, CSV
and JSON append in every mode; XML starts again.

## 13. Resilience (ADR-014)

| Piece | Contract | Behaviour |
|-------|----------|-----------|
| any `RetryPolicy` | `Contract\Resilience\RetryPolicy` | opt-in through `withRetry()`; the ecosystem's implementation is kariricode/async-primitives' `BackoffRetryPolicy` (ADR-019); the executor waits and the policy sees the original cause |
| `RateLimiterBridge(Source, RateLimiter, ThrottlePolicy)` | types `Contract\Resilience\RateLimiter` | `attempt(key, cost)` per record; reads `->allowed` and `->retryAfter`; waits up to `maxWaitSeconds`, else DF_5121; limiter errors propagate (fail closed) |
| `CircuitBreakerBridge(Stage, CircuitBreaker)` | types `Contract\Resilience\CircuitBreaker` | `execute()` is the gate: an open circuit surfaces as the breaker's `CallNotPermittedException` (Runtime, with `retryAfterSeconds`); failures follow the ErrorPolicy |
| `DeadLetterQueue` | — | per run, bounded retention, exact totals (ADR-004) |
| `Checkpoint` | — | atomic persistence of the last flushed index; at-least-once; a resumed run appends to the CSV or JSON file (ADR-023); not saved while a sink ignores its records; cleared on success (ADR-011) |

## 14. Observability (ADR-015)

| Signal | Source in DataFlow | Correlation |
|--------|--------------------|-------------|
| Logs | `LoggingBridge` (PSR-3 shape) | `trace_id`, `pipeline`, `stage`, `index`, `elapsed_us` |
| Metrics | `ObservabilityBridge` (meter) | stage name |
| Traces | `TraceId` per run, propagated with `withTraceId()`; span-shaped `StageExecuted` events | `run->traceId` on every event |
| Profiles | process-level profiler (out of scope) | per-stage timings above |

Redaction (A09:2025, E-047): `LoggingBridge` logs the error class, code and
kind but not the message, and reduces dead-letter reasons to their
`[DF_51xx]` code; `exposeExceptionMessages: true` opts in, with the
violations or the cause a DataFlow message leaves out (`FailureDetail`,
ADR-022). Observer,
dispatcher and meter failures are swallowed (fail-open).

## 15. Ecosystem bridges

| Bridge | Coupling | Target |
|--------|----------|--------|
| RateLimiterBridge, CircuitBreakerBridge, `withRetry(RetryPolicy)` | typed, `kariricode/contract` | rate limiter, circuit breaker, any retry policy |
| ValidatorBridge | duck-typed (ADR-005) | `$isValid`/`$errors` properties (Spec V4.3.3 E-042) or `isValid()`/`getErrors()`/`failedFields()` |
| SanitizerBridge, TransformerBridge | duck-typed | `sanitizedData` / `transformedData` properties, pre-4.x getters, arrays or `getData()` |
| NormalizerBridge | duck-typed | `normalize()`/`denormalize()(array $data, array $rules)`; reads `$normalizedData` (4.x) or `getNormalizedData()` (3.1) |
| ProcessorPipelineBridge | duck-typed | `process(mixed $input): mixed` — a processor-pipeline V4 `Pipeline` or any contract `Processor`; a returned object with `getErrors()` and `getProcessedData()` is unwrapped |
| MapperBridge | duck-typed | object → object: `map(object $source, class-string $target)` (kariricode AttributeMapper, Symfony ObjectMapper); unwraps `MappingResult::$target` / `getTarget()`; target class required (ADR-017) |
| ObjectNormalizerBridge | duck-typed | boundary steps: `hydrate()` → `denormalize(array, class)`, `extract()` → `normalize(object)` (kariricode AttributeNormalizer, Symfony normalizers) |
| LoggingBridge, EventDispatcherBridge, EventDispatcherObserver | typed on PSR-3 / PSR-14 | RunAware decorators and lifecycle observer; the decorators refuse Buffering/Expanding inner stages |
| ObservabilityBridge | duck-typed decorator | meter (no PSR covers metrics) |
| CachedSource | typed on PSR-16 | `kariricode/cache` or any `CacheInterface` |

The engine bridges stay duck-typed because the published contract's
`Validator`/`Sanitizer`/`Transformer` interfaces take one argument and no
field rules (ADR-005, narrowed by ADR-014).

## 16. Error model and code registry

Since 8.0.0 every failure is one final class (KaririCode Specification
4.8.1 §8.4, ADR-022): its private constructor fixes its `DfCode` case, it
extends the kariricode/exception base of exactly one `kariricode/contract`
family, and it carries an `ErrorKind` in `$kind` that refines the family
(ADR-018, ADR-021). Each named constructor states one rule in a fixed text
and runs `new self` itself, so the failure reports the line that called
it. What varies is typed data on the failure (`$stageName`,
`$recordIndex`, `$violations`, `$fields`, `$position`, `$status`, …); no
message repeats a value of a record, a dependency's text or what a
validator reported (E-047), and the dependency's failure stays the
previous exception. `FailureDetail` adds the violations, or that cause, to
a dead-letter reason and to the opt-in text of the LoggingBridge.

The four areas and `DataFlowException` are interfaces: `catch
(SourceException $e)` takes every failure of a source, and a halt under
the Fail policy (DF_5110) is a failure of the pipeline.

| State guard | canX() query |
|-------------|--------------|
| DF_5103 `PipelineAlreadyRunningException` | `Pipeline::isRunning()` |
| DF_5100 / DF_5101 `MissingSourceException` / `MissingSinkException` | `PipelineBuilder::canBuild()` |
| DF_5124 `CursorExhaustedException` | `DataCursor::valid()` |
| DF_5134 `SinkNotOpenException` | `CsvSink` / `JsonSink` / `XmlSink::isOpen()` |

Generated from the exception classes (`getCode()` returns the integer;
messages start with the bracketed form):

| Code | Class | Area | Family | Kind | Named constructors |
|------|-------|------|--------|------|--------------------|
| 5100 | `MissingSourceException` | Pipeline | Configuration | Configuration | `forPipeline()` |
| 5101 | `MissingSinkException` | Pipeline | Configuration | Configuration | `forPipeline()` |
| 5102 | `InvalidBatchSizeException` | Pipeline | Configuration | Configuration | `belowOne()` |
| 5103 | `PipelineAlreadyRunningException` | Pipeline | Configuration | StateGuard | `named()` |
| 5104 | `PipelineConfigurationException` | Pipeline | Configuration | Configuration | `flushIntervalBelowOne()`, `deadLetterCapacityNegative()`, `observersNotAList()`, `stagesNotAList()`, `checkpointWithBufferingStage()`, `invalidColumnDefault()`, `negativeRecordCounts()`, `malformedTraceId()` |
| 5105 | `CheckpointFailedException` | Pipeline | Runtime | Runtime | `notPersisted()` |
| 5106 | `RecordRejectedException` | Pipeline | Validation | Validation | `bySource()`, `bySchema()` |
| 5110 | `StageFailedException` | Pipeline | Runtime | Runtime | `halted()` |
| 5111 | `StageProcessingFailedException` | Stage | Runtime | Runtime | `onRecord()` |
| 5112 | `StageConfigurationException` | Stage | Configuration | Configuration | `undecoratable()`, `limitBelowOne()`, `capacityBelowOne()`, `noDeduplicationField()`, `expandOnly()`, `noGroupKey()`, `aggregationNotAnAggregation()`, `aggregationOutputsCollide()`, `validatorResultUnsupported()`, `circuitBreakerResultUnsupported()`, `mapperMethodMissing()`, `mapperTargetClassMissing()`, `mapperResultUnsupported()`, `normalizerMethodMissing()`, `denormalizerMissing()`, `objectNormalizerMissing()`, `normalizerResultUnsupported()`, `bridgeResultUnsupported()`, `processorMethodMissing()`, `sanitizerMethodMissing()`, `transformerMethodMissing()`, `validatorMethodMissing()`, `validatorResultUnreadable()` |
| 5113 | `InvalidRecordException` | Stage | Validation | Validation | `expansionNotRecords()`, `expanderNotIterable()`, `payloadNotAnArray()`, `payloadNotAnObject()`, `mapperNeedsAnObject()`, `renameWouldOverwrite()`, `violations()` |
| 5120 | `SourceOpenFailedException` | Source | Runtime | Runtime | `forSource()`, for sources of the application |
| 5121 | `SourceReadFailedException` | Source | Runtime | Runtime | `fromCause()`, `fileNotReadable()`, `fileNotOpened()`, `afterRow()`, `afterLine()`, `duplicateHeader()`, `notAnArray()`, `xmlNotOpened()`, `malformedXml()`, `xmlElementNotExpanded()`, `curlNotInitialised()`, `curlFailed()`, `requestFailed()`, `rateLimitExceeded()` |
| 5122 | `SourceFileNotFoundException` | Source | NotFound | NotFound | `atPath()` |
| 5123 | `SourceConfigurationException` | Source | Configuration | Configuration | `csvDialectInvalid()`, `timeoutBelowOne()`, `headerHasLineBreak()`, `paginationAmbiguous()`, `maxPagesBelowOne()`, `throttleOutOfRange()`, `ttlBelowOne()`, `cacheKeyNotDerivable()`, `skipRowsNegative()`, `factoryNotIterable()`, `schemeUnsupported()`, `hostNotAllowed()`, `xmlExtensionsMissing()` |
| 5124 | `CursorExhaustedException` | Source | Configuration | StateGuard | `currentCalled()` |
| 5125 | `SourceProtocolException` | Source | Protocol | Protocol | `paginationStalled()`, `cursorRepeated()`, `invalidJsonBody()`, `statusNotOk()` |
| 5130 | `SinkWriteFailedException` | Sink | Runtime | Runtime | `forSink()` |
| 5131 | `SinkFlushFailedException` | Sink | Runtime | Runtime | `forSink()`, for sinks of the application |
| 5132 | `SinkConfigurationException` | Sink | Configuration | Configuration | `xmlLayoutNamesEmpty()`, `noRoute()`, `routeMalformed()`, `xmlWriterMissing()`, `appendUnsupported()`, `invalidRootElement()` |
| 5133 | `UnsupportedValueException` | Sink | Validation | Validation | `ofType()`, `notJsonEncodable()`, `notXmlCharacters()`, `arrayInAttribute()` |
| 5134 | `SinkNotOpenException` | Sink | Configuration | StateGuard | `named()` |
| 5135 | `UnwritableRecordException` | Sink | Validation | Validation | `noRouteMatched()`, `payloadNotAnArray()`, `fieldsNotInHeader()`, `fieldNotWritable()`, `notJsonEncodable()`, `notXmlWritable()` |
| 5136 | `SinkIoFailedException` | Sink | Runtime | Runtime | `fileExists()`, `fileNotOpened()`, `shortWrite()`, `documentNotFinished()`, `flushFailed()`, `rowNotWritten()`, `headerNotRead()` |

## 17. Spec V4.3.3 compliance

The gates of §29.1 run as composer scripts through KaririCode Devkit
(ADR-020); every judgment call is in `docs/quality/QD-V433-COMPLIANCE.md`.
The numbers below were measured for 6.0.0 and stay as that record; those of
8.0 are in `docs/quality/QD-V480-COMPLIANCE.md`.

| Gate | Threshold | Measured for 6.0.0 (2026-11-27) |
|------|-----------|----------|
| `phpstan` | level max on `src`, cognitive ≤ 15 | 0 errors |
| `cs-check` | PER Coding Style | 0 of 169 files to fix |
| `complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 | 630 methods, 0 violations, empty baseline |
| `test` | green | 398 tests (unit 177, integration 27, regression 164, conformance 30) |
| `test-conformance` | green; C1–C4, families of all 26 factories, `DfCode` against CODE-BLOCKS.md, `#[CoversClass]` targets | 30 tests |
| `psalm` | errorLevel 1, 0 errors | 0 errors |
| `security` | validate, audit of both locks, secret scan, groups `security` and `fail-closed` | valid; no advisories; 0 secrets; 10 tests |
| `mutation` | MSI ≥ 80 % | 88.19 % (2032 mutants, 100 % covered) |
| `sbom` (§32) | CycloneDX 1.5 | 5 runtime, 127 development components |

## 18. Performance (measured)

`php bench/run.php` (200 000 records) — PHP 8.4.23 CLI, static build,
OPcache/JIT off, 1 vCPU; each scenario runs 3 times and the median is
reported; measured after every other gate on an otherwise idle machine:

| Scenario | records/s | peak memory |
|----------|----------:|------------:|
| generator → NullSink (executor overhead) | 731 193 | 6.0 MiB |
| Filter + Map | 244 512 | 6.0 MiB |
| CSV → Schema (3 columns) → JSONL file | 151 009 | 6.0 MiB |
| Deduplicate by field | 318 833 | 14.5 MiB |
| GroupBy, 100 groups (streaming) | 317 137 | 6.0 MiB |

Peak memory is `memory_get_peak_usage(true)`, which grows in 2 MiB chunks
of the Zend allocator; 4.2.0 measured 4 MiB for the same scenarios, one
chunk less. Medians on shared hardware still vary by several percent, so
4.2.0 → 5.0.0 throughput differences of that size are noise. Re-run the
script on the target hardware before relying on these numbers.

Throughput depends on the machine; instructions do not. The lane
`dataflow-pipeline` (`tools/quality/lane-pipeline.php`, ADR-022) runs one
pipeline over 1,000 records per pass: a schema coerces three fields, a
FilterStage drops one record in ten, a MapStage adds a field and a
NullSink takes the rest. On PHP 8.4.28 a steady pass costs 43,592,349
instructions with OPcache and 33,696,163 with the JIT, about 44,000 per
record; `composer perf-cachegrind` checks both within 1% of
`tools/quality/devkit-instructions.json` (Specification 4.8.1 §13.4).

## 19. File inventory

Generated from `src/` (first docblock line of each type).

| File | Kind | Summary |
|------|------|---------|
| `src/Core/Aggregation/Avg.php` | final class | Computes the arithmetic mean of a numeric field across a group |
| `src/Core/Aggregation/Collect.php` | final class | Collects all values of a field across a group into an array |
| `src/Core/Aggregation/Count.php` | final class | Counts the number of records in a group (field-agnostic) |
| `src/Core/Aggregation/First.php` | final class | Captures the first value of a field encountered in a group |
| `src/Core/Aggregation/Last.php` | final class | Captures the last value of a field encountered in a group |
| `src/Core/Aggregation/Max.php` | final class | Finds the maximum value of a field across all records in a group |
| `src/Core/Aggregation/Min.php` | final class | Finds the minimum value of a field across all records in a group |
| `src/Core/Aggregation/Sum.php` | final class | Sums numeric values of a field across all records in a group |
| `src/Attribute/DataPipeline.php` | final readonly class | Names and describes a class that defines a data pipeline, for the application's own registry or container |
| `src/Attribute/PipelineStage.php` | final readonly class | Names a stage class and gives it a priority, for the application's own registry or container |
| `src/Configuration/CsvDialect.php` | final readonly class | CSV dialect shared by CsvSource and CsvSink: separator, enclosure, escape, header row |
| `src/Configuration/ExecutionPolicy.php` | final readonly class | How records move through a run: flush cadence, batch size and failure policy |
| `src/Configuration/HttpOptions.php` | final readonly class | Transport options of HttpSource: timeout, headers and the SSRF host allowlist |
| `src/Configuration/HttpPagination.php` | final readonly class | How HttpSource walks pages: page-number or cursor extraction, with a page cap |
| `src/Configuration/Instrumentation.php` | final readonly class | Identity and telemetry of a pipeline: name, observers, progress and trace id |
| `src/Configuration/PipelineSettings.php` | final readonly class | Every tunable of a pipeline, grouped by concern (Parameter Object) |
| `src/Configuration/RecoveryPolicy.php` | final readonly class | How a run recovers: stage retries, dead-letter retention and checkpoints |
| `src/Configuration/ThrottlePolicy.php` | final readonly class | How RateLimiterBridge spends quota: key, cost per record and waiting budget |
| `src/Configuration/XmlLayout.php` | final readonly class | Document layout written by XmlSink: root element, record element, encoding |
| `src/Contract/Aggregation.php` | interface | Contract for aggregation functions applied within a GroupByStage |
| `src/Contract/BufferingStage.php` | interface | Capability contract for stages that emit only after the source is exhausted |
| `src/Contract/CheckpointAwareSink.php` | interface | A sink that a resumed run can continue instead of starting its output again |
| `src/Contract/DataRecord.php` | interface | Immutable unit of data flowing through a pipeline |
| `src/Contract/DeadLetterRoutingSink.php` | interface | Capability contract for sinks that also receive dead-lettered records |
| `src/Contract/ExpandingStage.php` | interface | Marker interface for stages that expand one record into zero or more records |
| `src/Contract/Pipeline.php` | interface | An executable pipeline binding a source, stage sequence and sink |
| `src/Contract/PipelineObserver.php` | interface | Lifecycle hook invoked by the executor around every run |
| `src/Contract/RunAware.php` | interface | A stage that needs the identity of the current run (trace id, pipeline name) |
| `src/Contract/Sink.php` | interface | Contract for data sinks that receive processed records |
| `src/Contract/Source.php` | interface | Contract for data sources that feed pipelines |
| `src/Contract/Stage.php` | interface | A single processing unit within a pipeline |
| `src/Contract/StatefulStage.php` | interface | Capability contract for stages that keep per-run state |
| `src/Core/DataCursor.php` | final class | Lazy, generator-backed cursor over a data source |
| `src/Core/FailureDetail.php` | final class | The text of a failure with what its message leaves out: the reason a record carries into the dead-letter queue or a skip, and the text the LoggingBridge writes when its owner opts in to messages |
| `src/Core/ImmutableRecord.php` | final readonly class | PHP 8.4 readonly implementation of DataRecord |
| `src/Core/PipelineDefinition.php` | final readonly class | Immutable, validated configuration of one pipeline |
| `src/Core/PipelineResult.php` | final readonly class | Immutable summary of one pipeline run |
| `src/Core/RunContext.php` | final readonly class | Identity of one execution of a pipeline definition: trace id, definition, start |
| `src/Core/StageResult.php` | final readonly class | Immutable outcome of a single stage execution |
| `src/DataFlow.php` | final class | Starts an import, export or transformation: a pipeline that reads records from a source, passes them through stages and writes them to a sink |
| `src/PipelineRunnerProxy.php` | final readonly class | Immutable fluent façade over PipelineBuilder with build() and run() terminals |
| `src/Enum/ErrorKind.php` | enum | Failure class of a DataFlow exception, following the KaririCode Spec V4.3 §8.1 taxonomy |
| `src/Enum/ErrorPolicy.php` | enum | Policy applied when a stage throws an exception |
| `src/Enum/PipelineMode.php` | enum | Execution mode for a pipeline run |
| `src/Enum/SaveMode.php` | enum | Determines how a file-based sink behaves when the target file already exists |
| `src/Enum/StageOutcome.php` | enum | Directive returned by a Stage to control pipeline flow |
| `src/Event/PipelineCompleted.php` | final readonly class | Emitted after a run finishes successfully, with its result |
| `src/Event/PipelineFailed.php` | final readonly class | Emitted when a run aborts; $lastProcessedIndex is -1 when no record was consumed |
| `src/Event/PipelineStarted.php` | final readonly class | Emitted before a run opens its source |
| `src/Event/RecordDeadLettered.php` | final readonly class | Emitted when a decorated stage dead-letters a record |
| `src/Event/StageExecuted.php` | final readonly class | Emitted after a decorated stage processed one record (span-shaped: stage, record, outcome, duration) |
| `src/Exception/CheckpointFailedException.php` | final class | A checkpoint that could not be written or renamed into place |
| `src/Exception/CursorExhaustedException.php` | final class | A read of the current record of a cursor that has none left |
| `src/Exception/DataFlowException.php` | interface | Every failure the DataFlow component throws: catch it to handle any of them in one place, then branch on `$kind` instead of parsing messages |
| `src/Exception/DfCode.php` | enum | The error codes of kariricode/dataflow: block 5100-5199 of the ecosystem registry under the prefix DF, so a log line or a dead-letter reason that starts with `[DF_5122]` names this package and one failure |
| `src/Exception/InvalidBatchSizeException.php` | final class | A batch size below 1 |
| `src/Exception/InvalidRecordException.php` | final class | A record a stage refuses: its payload, or what a collaborator made of it, breaks a rule of the stage |
| `src/Exception/MissingSinkException.php` | final class | A pipeline built without a sink |
| `src/Exception/MissingSourceException.php` | final class | A pipeline built without a source |
| `src/Exception/PipelineAlreadyRunningException.php` | final class | A run started while the same pipeline is running |
| `src/Exception/PipelineConfigurationException.php` | final class | A pipeline, its policies, its schema or its result built with settings that break a rule |
| `src/Exception/PipelineException.php` | interface | Pipeline configuration, lifecycle and halting failures (DF_5100-DF_5110) |
| `src/Exception/RecordRejectedException.php` | final class | A record the source or the schema rejected, which the Fail error policy turns into the failure of the run |
| `src/Exception/SinkConfigurationException.php` | final class | A sink, its XML layout or its routes, built with settings that break a rule |
| `src/Exception/SinkException.php` | interface | Sink emission failures (DF_5130-DF_5139) |
| `src/Exception/SinkFlushFailedException.php` | final class | A sink that failed to flush its buffer |
| `src/Exception/SinkIoFailedException.php` | final class | A file sink whose file could not be created, opened, written or finished |
| `src/Exception/SinkNotOpenException.php` | final class | A write to a sink that is not open |
| `src/Exception/SinkWriteFailedException.php` | final class | A sink that failed to write a batch |
| `src/Exception/SourceConfigurationException.php` | final class | A source, or its CSV, HTTP or throttle settings, built with values that break a rule |
| `src/Exception/SourceException.php` | interface | Source ingestion failures (DF_5120-DF_5129) |
| `src/Exception/SourceFileNotFoundException.php` | final class | A source file that does not exist |
| `src/Exception/SourceOpenFailedException.php` | final class | A source that failed to open |
| `src/Exception/SourceProtocolException.php` | final class | An HTTP source whose server answered outside the protocol the source follows |
| `src/Exception/SourceReadFailedException.php` | final class | A source that could not read its input: a file, a request, a document or its turn at a rate limiter |
| `src/Exception/StageConfigurationException.php` | final class | A stage, or the bridge of a stage, built with settings or collaborators that break a rule |
| `src/Exception/StageException.php` | interface | Record-level stage failures (DF_5111-DF_5119) |
| `src/Exception/StageFailedException.php` | final class | A stage failure that halts the pipeline under the Fail policy |
| `src/Exception/StageProcessingFailedException.php` | final class | A stage that failed while it processed a record |
| `src/Exception/UnsupportedValueException.php` | final class | A value a text sink cannot represent |
| `src/Exception/UnwritableRecordException.php` | final class | A record a sink cannot write: its payload breaks a rule of the format or of the routes |
| `src/Integration/CircuitBreakerBridge.php` | final readonly class | Guards a stage that calls an external service with kariricode/circuit-breaker |
| `src/Integration/EventDispatcherBridge.php` | final class | PSR-14 stage-level events around a stage, each carrying the run context |
| `src/Integration/EventDispatcherObserver.php` | final readonly class | Emits PipelineStarted / PipelineCompleted / PipelineFailed via PSR-14 |
| `src/Integration/LoggingBridge.php` | final class | PSR-3 structured logging around a stage, correlated by the run's trace id |
| `src/Integration/MapperBridge.php` | final readonly class | Maps each object payload to another class through an object mapper (object → object) |
| `src/Integration/NormalizerBridge.php` | final class | Stage adapter for kariricode/normalizer, in either direction (ADR-008) |
| `src/Integration/ObjectNormalizerBridge.php` | final readonly class | Turns rows into objects (hydrate) or objects into rows (extract) with an object normalizer |
| `src/Integration/ObservabilityBridge.php` | final class | Stage-level metrics for kariricode/observability (decorator, ADR-008) |
| `src/Integration/PolicyRouter.php` | final class | Maps a bridge-level ErrorPolicy onto a StageResult or a halt |
| `src/Integration/ProcessorPipelineBridge.php` | final class | Runs a processor or a kariricode/processor-pipeline Pipeline as a stage |
| `src/Integration/RateLimiterBridge.php` | final readonly class | Throttles a source with a kariricode/contract RateLimiter |
| `src/Integration/SanitizerBridge.php` | final class | Stage adapter for kariricode/sanitizer (duck-typed, ADR-008) |
| `src/Integration/TransformerBridge.php` | final class | Stage adapter for kariricode/transformer (duck-typed, ADR-008) |
| `src/Integration/ValidatorBridge.php` | final class | Stage adapter for kariricode/validator rule sets (duck-typed, ADR-008) |
| `src/Core/Pipeline/BatchPipeline.php` | final class | Synchronous executor of a PipelineDefinition: one source, a stage chain, one sink |
| `src/Core/Pipeline/PipelineBuilder.php` | final class | Describes a pipeline step by step (source, schema, stages, sink, error policy and recovery) and builds the PipelineDefinition that a run executes |
| `src/Provider/DataFlowServiceProvider.php` | final class | Makes a new PipelineBuilder available from the application's container |
| `src/Core/Resilience/Checkpoint.php` | final class | Durable progress marker enabling at-least-once resumption of a pipeline |
| `src/Core/Resilience/DeadLetterQueue.php` | final class | Bounded in-memory queue of dead-lettered records for one run |
| `src/Core/Schema/PipelineSchema.php` | final readonly class | Declarative payload contract validated before the first stage |
| `src/Core/Schema/Presence.php` | final readonly class | Whether a schema column must be present, and the default used when it is not |
| `src/Core/Schema/SchemaColumn.php` | final readonly class | Immutable specification of a single column in a PipelineSchema |
| `src/Core/Schema/SchemaResult.php` | final readonly class | Outcome of applying a PipelineSchema to one record |
| `src/Core/Schema/SchemaType.php` | enum | Supported column types in a PipelineSchema |
| `src/Core/Schema/SchemaViolation.php` | final readonly class | Describes a single schema constraint violation for a record field |
| `src/Core/Sink/ArraySink.php` | final class | In-memory sink that collects records into an array |
| `src/Core/Sink/BranchSink.php` | final class | Routes each record to the first sink whose predicate matches |
| `src/Core/Sink/CsvRowEnds.php` | final class | Finds where the last whole row of a CSV text with an escape character ends |
| `src/Core/Sink/CsvSink.php` | final class | Buffered CSV writer with fixed columns (Python csv.DictWriter semantics) |
| `src/Core/Sink/JsonSink.php` | final class | Buffered JSON Lines writer: one JSON document per line |
| `src/Core/Sink/NullSink.php` | final class | Discard sink — drops all records silently |
| `src/Core/Sink/OutputFile.php` | final class | The file of a CsvSink or a JsonSink: whole lines or none, and its place in a checkpoint |
| `src/Core/Sink/ValueFormatter.php` | final class | Converts payload values into the textual forms used by file sinks |
| `src/Core/Sink/XmlSink.php` | final class | Streaming XML writer; the inverse mapping of XmlSource |
| `src/Core/Source/ArraySource.php` | final class | In-memory source over a PHP array |
| `src/Core/Source/CachedSource.php` | final class | Caches the full record stream of an inner source (kariricode/cache or PSR-16) |
| `src/Core/Source/CsvSource.php` | final class | Streaming CSV reader: O(1) memory, one row per record |
| `src/Core/Source/GeneratorSource.php` | final class | Source backed by a factory returning a Generator or any iterable |
| `src/Core/Source/HttpSource.php` | final class | Paginated JSON REST source (page-number or cursor pagination) |
| `src/Core/Source/JsonSource.php` | final class | JSON Lines (default) or JSON-array reader |
| `src/Core/Source/MergeSource.php` | final class | Concatenates several sources (UNION ALL) into one record stream |
| `src/Core/Source/XmlSource.php` | final class | Streaming XML reader: one record per matching element, O(record) memory |
| `src/Core/Stage/DeduplicateStage.php` | final class | Drop records whose fingerprint was already seen in the current run |
| `src/Core/Stage/DropStage.php` | final class | Removes the declared fields from the record payload |
| `src/Core/Stage/EnrichStage.php` | final class | Enrich record payloads by merging data from an external source |
| `src/Core/Stage/FilterStage.php` | final class | Filter records using a predicate closure |
| `src/Core/Stage/FlatMapStage.php` | final class | Expand one record into zero or more records |
| `src/Core/Stage/GroupByStage.php` | final class | Hash aggregation: groups records by key fields and aggregates each group |
| `src/Core/Stage/LimitStage.php` | final class | Halts the pipeline after emitting at most N records |
| `src/Core/Stage/MapStage.php` | final class | Transform record payloads using a mapping closure |
| `src/Core/Stage/RenameStage.php` | final class | Renames payload fields according to a mapping |
| `src/Core/Stage/SelectStage.php` | final class | Retains only the declared fields from the record payload |
| `src/Core/Stage/SortStage.php` | final class | Buffers all records and emits them sorted when finalize() is called |
| `src/Core/Stage/TapStage.php` | final class | Execute a side effect on each record without transforming it |
| `src/Core/Stage/ValidateStage.php` | final class | Validate payloads with a callable and route invalid records by policy |
| `src/ValueObject/RecordCounts.php` | final readonly class | Record tallies of one run: consumed, emitted, skipped and dead-lettered |
| `src/ValueObject/RunOutcome.php` | final readonly class | How a run ended: retained dead letters, stop reason and resume point |
| `src/ValueObject/TraceId.php` | final readonly class | W3C Trace Context trace-id that correlates every signal of one pipeline run |

## 20. Roadmap

- L2 Reactive: a Fiber/event-loop executor with non-blocking sources.
- A contract family for state guards: kariricode/contract has none, so
  DataFlow follows the async stack's reading (Configuration, ADR-019).
