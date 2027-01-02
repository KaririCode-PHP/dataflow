# Changelog

All notable changes to KaririCode\DataFlow are documented here.

Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versions follow [Semantic Versioning](https://semver.org/).

---

## [Unreleased]

### Changed

- A run with a `BranchSink` resumes from its checkpoint also when one of the sinks leaves an existing file alone
  (`SaveMode::IgnoreIfExists`). It started from the beginning, and a sink with `Append` beside it got its rows again.

### Fixed

- `CsvSink` and `JsonSink` with `SaveMode::Append` start on a new line when the last line of the file has no line feed.
  The first new row was joined to it.
- A resumed run removes a cut row of a CSV file also when the dialect has an escape character and a cell before it
  ends in that character. The cut row stayed, and the next one was joined to it.

### Documentation

- The documentation recommends an empty `escape` in `CsvDialect`, which is the default.

### Tests

- The conformance test finds the sources also in a checkout whose path has a directory named `src`.
- `composer mutation` runs only the test cases that cover a mutant. The campaign takes half the time in CI and has the
  same result.

## [8.2.1] - 2026-12-30

### Changed

- `ProcessorPipelineBridge` reads the errors and the data of a result by its methods
  `hasErrors()`, `getErrors()` and `getProcessedData()`. It no longer names the type
  `Processor\ProcessingResult` of `kariricode/contract`, which Contract 3.0 removes. A
  result of that type works as before. A result of another type that has these methods goes
  on when its `hasErrors()` says false, even if `getErrors()` lists something; 8.2.0 refused
  it. A `hasErrors()` that is not public, or that needs an argument, is not asked.
- The package declares KaririCode Specification 4.11.1. Its erratum lists the types that
  Contract 3.0 removes, and changes no rule for this library.

### Documentation

- The README, under *Compatibility*, ADR-006, ADR-010, ADR-023 and the new ADR-024 name
  what 8.2.0 refuses or does in another way than 8.1.1 as exceptions to the compatibility
  promise: in `XmlSink`, in `HttpSource` without ext-curl, in the array mode of
  `JsonSource`, in a run that goes on from a checkpoint, and three failures that 8.1.1 did
  not report.
- SPEC-001 and CONTRIBUTING.md call ARFA level 1 by its name in the standard, Core, and
  SPEC-001 says what the standard asks for at that level.
- SECURITY.md describes the supply chain: why each runtime dependency is needed, how the
  locks are audited, how the SBOM is written and how releases are signed.

## [8.2.0] - 2026-12-28

### Security

- Without ext-curl, `HttpSource` sent the `Authorization` and `Cookie` headers to the
  host a redirect points to. A redirect to another scheme, host or port no longer gets
  them, as with ext-curl. Other headers, such as `X-Api-Key`, still go along: set
  `allowedHosts` when you send one.
- Without ext-curl, `HttpSource` with `allowedHosts` read the body of a redirect as
  records. It now fails with `SourceProtocolException`, as with ext-curl.
- `XmlSink` refuses a record with a character that XML excludes (such as a null byte
  or a vertical tab) or a text that is not UTF-8, with `UnwritableRecordException`.
  Before, one such value made the whole document unreadable, or was cut without a
  word, and the run ended with success. Remove these characters in a `MapStage` when
  your input can hold them.

### Fixed

- `CsvSink` reported a row as written when only a part of it fit on the disk: the run
  ended with success, or the checkpoint moved past the row and it was never written.
  It now fails with `SinkIoFailedException`, and `CsvSink` and `JsonSink` take the cut
  line out of the file, so that the next run does not join a row to it.
- A run that resumes from a checkpoint appends to the file of the earlier run, in
  every `SaveMode` of `CsvSink` and `JsonSink`. Before, `Overwrite` (the default)
  emptied the file and lost the rows before the checkpoint, `IgnoreIfExists` dropped
  the rows after it, and `ErrorIfExists` stopped every resumed run. A CSV file without
  a header row keeps the columns of the earlier run.
- A run with a checkpoint and an `XmlSink`, also inside a `BranchSink`, starts from the
  beginning after a crash. Before, it replaced the document and wrote only the
  remaining records.
- A checkpoint belongs to the file it was saved for. When the sink has another path, or
  the file has lost rows, the run starts from the beginning under its `SaveMode`
  instead of writing only the remaining rows.
- A checkpoint that 8.1.1 left does not name its file. The next run goes on in the CSV or
  JSON Lines file that it finds. When that file is gone, the new one lacks the rows before
  the checkpoint, as with 8.1.1. With `IgnoreIfExists`, an existing file stays as it is and
  a missing one is written whole. To be sure of a whole file, delete the file and the
  checkpoint before the first run with 8.2.0.
- A run that crashed before its first checkpoint left a partial file, which
  `IgnoreIfExists` then ignored and `ErrorIfExists` refused. The next run with the same
  checkpoint writes that file again.
- `ArraySink` keeps its records when a run resumes in the same process.
- Two checkpoint names that lead to the same file, such as `orders/eu` and `orders_eu`,
  no longer take the position of each other.
- Without ext-curl, `HttpSource` resolves a relative redirect as ext-curl does. A
  target such as `items` or `//host/path` led to a wrong URL.
- Without ext-curl, a redirect to a target with a null byte left `run()` as a
  `ValueError`. It is a `SourceProtocolException` now.
- Require a JSON array root in array-mode input, including when object keys are numeric.
- Close ignored CSV, JSON and XML sinks correctly so later writes are rejected.
- Reject incompatible defaults when strict mode is enabled after declaration;
  preserve the untouched input record and report the schema violation.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- While `IgnoreIfExists` leaves an existing file alone, no checkpoint is saved. After a crash the run
  starts from the beginning, for every sink of a `BranchSink`: one with `Append` beside it gets its rows
  again. 8.1.1 saved a checkpoint and skipped those records.
- The tests that expect a refusal form the PHPUnit group `fail-closed`, which
  `composer security` runs.
- Adopt KaririCode DevKit 1.15.0 and its first-party cognitive
  complexity checks (Specification 4.10.1, E-099), replacing the abandoned
  external rule. CI PHAR pins and the tool lock are updated; the analysis
  scope and complexity limits are unchanged.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- `HttpOptions` and `SECURITY.md` say what `timeoutSeconds` limits without ext-curl,
  and that the size of a response has no limit.
- State that DataFlow never raises `SourceOpenFailedException` and
  `SinkFlushFailedException`: they are for sources and sinks of your own.
- `TapStage`: the callback must bear repetition, because a retry or a resumed run
  can call it again for the same record.
- SPEC-001 describes the 8.x releases.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).
- Streamline the README around a runnable tutorial; move advanced recipes, migration and exception details to dedicated guides.

### Tests

- Extend aggregation, stage, JSON input, sink lifecycle, recovery and cache contract coverage.

## [8.1.1] - 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [8.1.0] - 2026-12-18

### Added

- `DataFlowServiceProvider` is declared under `extra.kariricode.providers` of composer.json,
  so kariricode/framework 6.1 boots it when the package is installed
  (framework ADR-021); an application that builds it with its own
  configuration passes that instance, which takes the place of the
  declared class.

## [8.0.1] — 2026-12-18

### Fixed

- The two inline type overrides of `XmlSource` name the tool limitation
  they work around: Psalm types an element of a `DOMNodeList` and of a
  `DOMNamedNodeMap` as `mixed` (E-077). No behaviour changes.

## [8.0.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1: one final class per
failure, one named constructor per rule, typed data instead of text, and
no message that repeats a value of a record or a dependency's text
(ADR-022). The README maps every 7.x factory to its 8.0 class.

### Changed

- **Breaking:** each `DfCode` case has its own final class, whose private
  constructor fixes the code: 24 classes replace the 13 of ADR-021
  (`PipelineRuntimeException`, `PipelineValidationException`,
  `StageRuntimeException`, `StageValidationException`,
  `SourceRuntimeException`, `SourceNotFoundException`,
  `SinkRuntimeException` and `SinkValidationException` are gone; the
  configuration and protocol classes keep their names). `catch` of an
  area, of `DataFlowException` or of a contract family keeps working.
- **Breaking:** every rule has a named constructor in a fixed text, and no
  named constructor takes the text of its message:
  `StageConfigurationException::limitBelowOne()`,
  `SourceReadFailedException::afterRow()`,
  `SourceProtocolException::statusNotOk()`,
  `SinkIoFailedException::shortWrite()` and 102 more replace
  `invalidConfiguration()`, `recordInvalid()`, `readFailed()`,
  `protocolError()`, `ioFailed()` and `recordRejected()` (SPEC-001 §16).
- **Breaking:** three codes move. An invalid record is DF_5113
  (`InvalidRecordException`, was DF_5111), a record a sink cannot write is
  DF_5135 (`UnwritableRecordException`, was DF_5130), and a file a sink
  cannot create, write or finish is DF_5136 (`SinkIoFailedException`, was
  DF_5131, the code of a failed flush).
- **Breaking:** no message repeats what a validator reported, a
  dependency's text (JSON, libxml, cURL), a URL, the key of a rate limiter
  or the columns of a record (E-047). They are typed data on the failure
  (`$violations`, `$fields`, `$position`, `$status`, `$curlError`,
  `$waitedSeconds`, `$returnedType`, …) or its previous exception; a
  refused value keeps only its type. Identifiers are quoted as JSON
  strings (`"name"`).
- **Breaking:** `PolicyRouter::invalid()` takes the `InvalidRecordException`
  of the rule the record broke: `invalid(policy:, record:, error:)`.
- A record the source rejects under the Fail policy raises
  `RecordRejectedException::bySource()` with the source's reason in
  `$deadLetterReason`; a record that breaks the schema raises
  `bySchema()` with the fields in `$fields`.
- Dead-letter reasons, and the text `LoggingBridge` logs with
  `exposeExceptionMessages: true`, keep the violations or the cause a
  message leaves out (`FailureDetail`, internal).
- `HttpSource` no longer builds a redacted URL for its messages: no
  message names the URL.
- Tests carry `#[Test]` and no `test` prefix (§19.8); `ExceptionShapeTest`
  and `TestNamesTest` check §8.4 and §19.8.

### Added

- `SchemaResult::fields()`: the fields its violations name.
- The lane `dataflow-pipeline` and `composer perf-cachegrind`: 1,000
  records per pass through a schema, a filter and a map, against the
  baseline in `tools/quality/devkit-instructions.json` (§13.4); SPEC-001
  §18 states its counts beside the throughput.
- `NamedConstructorsTest`: the message, the data and the cause of every
  named constructor.
- Devkit 1.9.0 in CI, pinned by its SHA-256.

---

## [7.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 6.x | 7.0 |
  |---|---|
  | `KaririCode\DataFlow\Aggregation\` | `KaririCode\DataFlow\Core\Aggregation\` |
  | `KaririCode\DataFlow\Pipeline\` | `KaririCode\DataFlow\Core\Pipeline\` |
  | `KaririCode\DataFlow\Resilience\` | `KaririCode\DataFlow\Core\Resilience\` |
  | `KaririCode\DataFlow\Schema\` | `KaririCode\DataFlow\Core\Schema\` |
  | `KaririCode\DataFlow\Sink\` | `KaririCode\DataFlow\Core\Sink\` |
  | `KaririCode\DataFlow\Source\` | `KaririCode\DataFlow\Core\Source\` |
  | `KaririCode\DataFlow\Stage\` | `KaririCode\DataFlow\Core\Stage\` |

- The tests mirror the new folders and `tests/` keeps only the three
  suites of §31 with the prelude of the examples and the fixtures and
  support they share (`Regression` becomes `Integration/Regression`).
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 132 calls.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.
- **Breaking for implementations:** a class that implements an interface
  of the package keeps the parameter names the interface declares. The
  package calls `PipelineObserver::onFailure()` with named arguments
  (§30), and PHP binds a named argument by the name the implementation
  gives.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [6.1.0] — 2026-12-12

The rule-engine bridges read the result contracts of kariricode/contract
2.13.0 (its ADR-010), which repairs two of them for the current engines.

### Fixed

- `SanitizerBridge` and `TransformerBridge` threw StageConfigurationException
  (DF_5112) on every array record with sanitizer 2.0 or later and
  transformer 3.0 or later: they looked for `$sanitizedData`,
  `$transformedData` and their getters, the names before those releases,
  while the results expose `$sanitized` and `$transformed`. They now read
  the contract first, then those two properties, then the older names.
  The suite missed it because its fakes kept the old names;
  `tests/Regression/ResultContractsTest.php` covers both shapes.

### Added

- `ValidatorBridge` reads a `KaririCode\Contract\Result\ValidationResult`
  (validator 3.2 and later) through `$isValid` and `$errors`; the reason of
  a rejected record lists the messages by field, as before. Other results
  keep the duck-typed path.

### Changed

- Requires kariricode/contract ^2.13.

---

## [6.0.0] — 2026-11-27

Aligned with the ecosystem's retry policy and the PSR collaborators
(ADR-019, 2026-10-02), then with the exception model of
kariricode/exception 2.0 and the ecosystem toolchain (ADR-020, ADR-021,
2026-11-27). Upgrade table in the README.

### Changed — breaking
- The thirteen failure classes extend the kariricode/exception base of their
  family and own their factories: `SourceException::fileNotFound()` becomes
  `SourceNotFoundException::fileNotFound()`. `DataFlowException` and the four
  areas are interfaces; `catch` works as before (ADR-021).
- The code constants are gone: `DfCode` holds the codes, `$e->errorCode` is
  the case and `getCode()` the integer. Messages keep the `[DF_51xx]` prefix.
- The SPL parent follows the family: Configuration and Validation failures
  are `\LogicException`s, no longer `\RuntimeException`s.
- `kariricode/exception ^2.0.2` is a runtime dependency.
- State guards (`alreadyRunning`, `cursorExhausted`, `notOpen`) implement the
  `Configuration` family instead of `Runtime`, so retry policies never repeat
  them.
- `CircuitBreakerBridge` no longer calls `isOpen()` before `execute()`: an open
  circuit surfaces as the breaker's `CallNotPermittedException` (Runtime, with
  `retryAfterSeconds`). In 5.x it was a Validation failure, which the
  ecosystem's retry predicate never repeats.
- `LoggingBridge` takes a PSR-3 `LoggerInterface`, `EventDispatcherBridge` and
  `EventDispatcherObserver` a PSR-14 `EventDispatcherInterface`, `CachedSource`
  a PSR-16 `CacheInterface`. New runtime dependencies: `psr/log ^3.0`,
  `psr/event-dispatcher ^1.0`, `psr/simple-cache ^3.0` (interfaces only).

### Removed — breaking
- `RetryStrategy` and `ExponentialBackoff`: use any `RetryPolicy`, such as
  kariricode/async-primitives' `BackoffRetryPolicy::default()`.
- The ignored second argument of `ProcessorPipelineBridge`, as 5.0.1
  announced: `new ProcessorPipelineBridge($processor, 'name')`.

### Changed
- Toolchain (ADR-020): KaririCode Devkit installs PHPUnit 11.5.56, PHPStan
  2.3.7 with the cognitive-complexity rule, Psalm 6.19.1, PHP-CS-Fixer
  3.95.27 and Infection 0.35.5 from `devkit.php`; PHPMD and the level-0
  PHPStan config give way to the ecosystem's `tools/complexity.php`.
  `composer infection` becomes `composer mutation`.
- `kariricode/contract` resolves from Packagist: the path repository of
  ADR-016 is gone and `composer.lock` names Packagist only.
- `composer security` also audits the toolchain lock and runs the shared
  secret scan; CI runs the gates on PHP 8.4 and the suites on PHP 8.5
  with the lowest dependencies.
- `extra.kariricode.error-code-range` is `DF 5100–5199`; `branch-alias`
  `dev-main` → `6.x-dev`.

### Added
- `Exception\DfCode` and `CodeBlockRegistryTest`, which checks it against
  CODE-BLOCKS.md of kariricode/exception.
- `Version6Test`: an open circuit reaches the retry policy as a retriable
  Runtime failure with its hint; validation failures and state guards are
  not retried.

## [5.1.0] — 2026-10-02

Mapping and exception families aligned with the rest of the ecosystem
(ADR-017, ADR-018).

### Changed
- `MapperBridge` maps object → object through `map(object $source, string
  $targetClass)`, the API of kariricode/mapper's `AttributeMapper` and of
  Symfony's ObjectMapper, and unwraps `MappingResult::$target` (4.x) or
  `getTarget()` (3.1). The target class is required; array payloads follow
  the ErrorPolicy with a reason naming the fix. The 5.0 bridge called
  methods the mapper does not have and failed on every record.
- Exceptions implement `kariricode/contract` 2.11.0 families: the area
  classes are abstract and each factory returns a final leaf such as
  `SourceNotFoundException` (`Contract\Exception\NotFound`). Codes, messages
  and factories are unchanged; `ErrorKind` refines the family, and state
  guards belong to `Runtime`.
- `kariricode/contract` requirement: `^2.11`.

### Added
- `ObjectNormalizerBridge::hydrate()` (array → object) and `::extract()`
  (object → array) over `denormalize()` / `normalize()`.
- `DataFlowServiceProvider` implements `Contract\DI\ServiceProvider`
  (`register()`, `boot()`); `bindings()` stays.
- Tests against real implementations: the row → object → object → row flow
  runs on Symfony's ObjectNormalizer and ObjectMapper (development
  dependencies); a conformance test calls all 26 factories and checks the
  family of each.

### Removed
- `MapperBridge` without a target class (extraction): use
  `ObjectNormalizerBridge::extract()`.

## [5.0.1] — 2026-10-02

Corrections found by checking DataFlow against the other KaririCode
components and kariricode/contract 2.11.0. No public signature changes.

### Fixed
- `ProcessorPipelineBridge` called `process(attribute: …, input: …)`. A
  processor-pipeline V4 `Pipeline` takes one argument
  (`process(mixed $input): mixed`), so every record failed with "Unknown
  named parameter". It now calls `process($payload)` and still unwraps a
  contract `ProcessingResult`. The second constructor argument is ignored
  and will be removed in the next major.
- `NormalizerBridge` read `data`/`getData()`, which `NormalizationResult` does
  not have, so every record failed with DF_5112. It now reads
  `$normalizedData` (4.x) or `getNormalizedData()` (3.1).
- The `kariricode/cache` suggestion in `composer.json` credited `CachedSource`
  with an eviction policy it does not implement.

### Added
- "Side effects" (criterion C3 of Spec V4.3.3 §17) in all 111 type
  docblocks; the conformance suite checks C1 to C4.
- Supply chain (Spec V4.3.3 §32, ADR-016): `composer.lock` is committed;
  `composer sbom` writes a CycloneDX 1.5 SBOM; `.github/workflows/ci.yml`
  runs every gate with actions pinned by commit SHA. The contract fixture
  used for verification now matches the 2.11.0 API.
- Regression tests against the result shapes the real components ship
  (`BridgeShapesTest`).

### Changed
- README follows the ecosystem's 13-section layout, with new "Ecosystem
  Position" and "Configuration" sections.
- CONTRIBUTING: documentation criteria C1–C5, supply chain, development
  setup, and the 1000-1499 range renamed to AsyncPrimitives.

### Known issues
- `MapperBridge` does not match kariricode/mapper 3.1+ (object sources,
  `MappingResult`); redesigned in 5.1.0.

## [5.0.0] — 2026-10-01

Migration to the KaririCode Specification V4.3.3: ARFA 1.3 **L1
Structural**, OWASP ASVS 5.0 level 2. A breaking release; the upgrade
table is in the README ("Upgrading from 4.x to 5.0"); the decisions are
ADR-013, ADR-014 and ADR-015; measured gates are in
`docs/quality/QD-V433-COMPLIANCE.md`.

### Fixed — defects carried by 4.2.0
- `RateLimiterBridge` never throttled: it cast the limiter's decision object
  to `bool`, which is always `true`. It now reads `allowed` and `retryAfter`
  from `Contract\Resilience\RateLimitDecision`.
- `SanitizerBridge` and `TransformerBridge` failed every record (DF_5112)
  against the real 4.x engines, whose results expose `sanitizedData` and
  `transformedData`. Those properties, the pre-4.x getters, arrays and
  `getData()` are now accepted.
- `XmlSource::generate()` nested control structures four deep (budget: 3).
- The 4.2.0 archive carried empty directories named `src/{Schema,…}` and
  `tests/Unit/{…}` from a failed shell brace expansion.
- A test asserted libxml's exact error wording and failed with the system
  libxml used by PHP 8.4.26; it now checks DataFlow's own contract.
- README: three examples were wrong even for 4.2.0 (argument order and
  names of `CircuitBreakerBridge`, `RateLimiterBridge`,
  `ObservabilityBridge`), a link pointed at a missing ADR, the cache was
  credited with an eviction policy it does not implement, and the
  coercion table understated the schema's rules.

### Added
- `RunContext` and a W3C `TraceId` per run, on the result, every event,
  every observer call and every `LoggingBridge` entry; `withTraceId()`
  joins an upstream trace; `RunAware` stages receive the context.
- `ErrorKind` on every exception (Configuration, StateGuard, NotFound,
  Validation, Protocol, Runtime); codes 5125 (`protocolError`) and 5134
  (`notOpen`); `canX()` queries: `Pipeline::isRunning()`,
  `PipelineBuilder::canBuild()`, `CsvSink`/`JsonSink`/`XmlSink::isOpen()`.
- Parameter Objects: `PipelineSettings` (`ExecutionPolicy`,
  `RecoveryPolicy`, `Instrumentation`), `CsvDialect`, `XmlLayout`,
  `HttpPagination`, `HttpOptions`, `ThrottlePolicy`, `ExponentialBackoff`,
  `RecordCounts`, `RunOutcome`, `Presence`; `PipelineSchema::optional()`.
- Security controls: `HttpOptions::$allowedHosts` (SSRF allowlist; redirects
  are not followed when set), CR/LF refused in HTTP headers,
  `CsvSink(escapeFormulas: true)` (opt-in), `LoggingBridge` redacts
  exception messages and dead-letter reasons by default.
- `RetryStrategy` implements `Contract\Resilience\RetryPolicy`; the executor
  waits; the policy sees the original cause and never undercuts a circuit
  breaker's `retryAfterSeconds`.
- Quality gates of Spec V4.3.3 §29.1 as composer scripts (`phpstan` at level
  max, `cs-check`, `complexity`, `test`, `test-conformance`, `psalm` at
  errorLevel 1, `security`, `infection`); a conformance suite for the V4.3
  rules; security tests for secrets, dependency constraints, XXE and the
  SSRF redirect path.
- `LICENSE` (MIT); SPEC-001 rewritten for 5.0; ADR-013, ADR-014, ADR-015;
  compliance report.

### Changed — breaking
- Runtime dependency on `kariricode/contract ^2.10` (interfaces only). 2.10.0
  is not tagged on Packagist yet: use a path repository (README).
- Composer metadata moved from `extra.arfa` to `extra.kariricode`
  (`arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3).
- `PipelineDefinition(source, stages, sink, PipelineSettings)`; `name()`.
- Observers and events take a `RunContext`.
- `ImmutableRecord(index, payload, tags, ?deadLetterReason)`: the dead-letter
  flag is derived from the reason.
- `PipelineResult(TraceId, RecordCounts, elapsedSeconds, RunOutcome)`; the
  public read properties are unchanged.
- `CsvSource`, `CsvSink`, `XmlSink`, `HttpSource`, `RateLimiterBridge`,
  `RetryStrategy` and `NormalizerBridge` take the Parameter Objects above.
- `CircuitBreakerBridge` and `RateLimiterBridge` require the contract ports.
- `write()` before `open()` raises DF_5134 (was DF_5131); HTTP status and
  invalid JSON errors raise DF_5125 (was DF_5121).

### Removed
- `RetryStrategy::execute()`; the `DataFlow::run()` retry argument;
  `EventDispatcherBridge::emitStarted()`, `emitCompleted()`, `emitFailed()`
  (use `EventDispatcherObserver`); the `pipelineName` arguments of
  `LoggingBridge` and `EventDispatcherBridge`; the `stageName` argument of
  `NormalizerBridge`.

## [4.2.0] — 2026-09-29

First release verified by execution (PHP 8.4.23, PHPUnit 11.5, PHPStan 2
level 9). 4.1.x could not run any pipeline; see "Critical" below.

### Fixed — critical (found by running the code)
- `BatchPipeline::run()` called `hrtime(as_num: true)`; the parameter is
  `$as_number`, so **every run threw `Error`**. Same defect in LoggingBridge,
  EventDispatcherBridge and ObservabilityBridge.
- `PipelineSchema` did not compile (positional argument after a named one):
  the whole schema feature was unusable.
- Dead-lettered records never reached the sink: `BranchSink::validInvalid()`
  could not work (ADR-010).
- ArraySink reported `writtenCount() = 0` after runs shorter than one batch
  (`close()` skipped the final flush).

### Fixed — semantics
- Executor: foreign exceptions from any stage now follow the ErrorPolicy
  (only `StageException` did); FlatMap failures were silently lost; records
  admitted before a Stop skipped the remaining stages; buffering stages were
  not finalized after an upstream Stop (`Limit → GroupBy` produced nothing);
  schema rejects were missing from `processedCount`; the dead-letter queue
  accumulated across runs and under-reported overflow; `count()` of the
  source was called on every progress tick; MicroBatch behaved exactly like
  Batch; a stop reason `'0'` was ignored.
- Stage- and bridge-level `ErrorPolicy::Fail` was overridden by the pipeline
  policy; it now halts (DF_5110).
- Schema: date-only values carried the current time (missing `!` format
  prefix); impossible dates rolled over; `'--5'` became 0; integer overflow
  saturated; booleans were case-sensitive; String coercion of arrays/objects
  crashed the run; non-array payloads were silently discarded.
- Stages: Select ignored the declared order; Rename collisions overwrote
  data depending on key order; Sort used a non-transitive comparator;
  Dedup `byField()` collapsed null/''/1/'1'; Limit/Dedup/GroupBy/Sort kept
  state across runs; ValidateStage treated `[]` (no errors) as a failure
  and its documented example did not compile.
- Aggregations: Min/Max treated null as a value (`[5, null, 7]` → 7);
  Collect unique compared as strings and kept nulls.
- Sources: ArraySource crashed on associative arrays; CsvSource kept the
  UTF-8 BOM, emitted blank lines as records and silently truncated extra
  fields; JsonSource array mode crashed on unreadable files and iterated
  object roots; XmlSource dropped CDATA, overwrote mixed text, silently
  truncated malformed documents and re-read expanded subtrees; MergeSource
  produced colliding indices; CachedSource never closed the inner source
  after a miss and lost dead-letter state.
- Sinks: CsvSink misaligned columns when key order differed; unchecked
  `fwrite`/`fputcsv`; XmlSink could not write what XmlSource reads and
  left broken documents on failure; BranchSink opened a shared sink twice
  (truncating CSV files) and double-counted it; DateTime values crashed
  CSV/XML sinks.
- Bridges: `method_exists()` on array results threw `TypeError`;
  ValidatorBridge used a method the kariricode/validator result does not
  have; CircuitBreakerBridge dead-lettered every inner failure regardless
  of policy; RateLimiterBridge retried only once.
- `PipelineRunnerProxy` was mutable: branching a partially built pipeline
  aliased both branches.

### Security
- CachedSource keys derive from the source configuration: two CsvSource
  with the same file name in different directories (e.g. tenants) no
  longer share an entry. Sources with closures require an explicit key.
- HttpSource accepts only http/https (redirects included, max 5) and
  redacts query strings and credentials from error messages.
- XmlSource parses with LIBXML_NONET.

### Changed — breaking
- Error codes are integers (`getCode()`), messages prefixed `[DF_51xx]`;
  `getErrorCode()` removed; `DataFlowException` is abstract (ADR-012).
- `PipelineSchema::apply()` returns `SchemaResult`.
- `successRate()` = 1 − deadLetterCount / processedCount.
- CSV default escape is `''` (RFC 4180).
- `FlatMapStage::process()` throws; decorating bridges refuse buffering and
  expanding stages.
- `StageOutcome::Stop` drops the stopping record (documented; unchanged
  executor behaviour, previous docs said otherwise).
- composer `extra.arfa.level` corrected from 2 to **1 (Core)**.

### Added
- Contracts `StatefulStage`, `DeadLetterRoutingSink`, `PipelineObserver`;
  `EventDispatcherObserver`; `SchemaResult`; `ValueFormatter`;
  `PolicyRouter`.
- Builder/proxy: `withRetry()`, `withDeadLetterCapacity()`, `flushEvery()`,
  `withCheckpoint()`, `observedBy()`, `build()`.
- Checkpoint integrated in the executor (at-least-once, atomic writes).
- `PipelineResult::deadLetterOverflow()`, `wasResumed()`,
  `resumedFromIndex`; `DeadLetterQueue::retainedCount()/droppedCount()`;
  `DeduplicateStage::isSaturated()`; `HttpSource` `maxPages`.
- GroupByStage streams (O(groups) memory).
- `tests/Regression` (79 tests), `tests/Conformance` (15 structural checks),
  `phpstan.neon` (level 9), `bench/run.php`, composer scripts `check`,
  `test`, `test-conformance`, `analyse`.

### Documentation
- SPEC-001 rewritten for 4.2 (generated error-code table and file
  inventory; measured performance replaces unverified figures).
- ADR-004/005 split and normalized; ADR-006/007/008 normalized; amendments
  to ADR-002/003/008/009; new ADR-010, ADR-011, ADR-012.

## [4.1.2] — 2026-05-29

### Critical Bug Fixes (Deep Review)

- **BUG-11** (HIGH): `GroupByStage` group-key encoding rewritten. The previous string round-trip (`makeGroupKey`/`buildGroupKey`) crashed on values containing `|` (undefined-array-key error), collided on `serialize()`d non-scalar values, and silently stringified integer/float keys in the output payload. Grouping now buckets by a one-way `serialize()` hash while preserving original key values and types via `extractKeyValues()`.
- **BUG-13** (HIGH): `CsvSource` no longer crashes on malformed rows. In PHP 8, `array_combine()` throws `ValueError` (not `false`) when header and row column counts differ; the dead `!== false` guard let this propagate uncaught out of the generator. Rows are now padded/truncated to the header width so malformed rows become dead-letterable records.
- **BUG-12** (MED): `HttpSource` error-host interpolation fixed. `'http:' . parse_url(...) ?? 'unknown'` parsed as `('http:' . parse_url(...)) ?? 'unknown'` due to operator precedence, making the `'unknown'` fallback dead code. Wrapped `parse_url()` in parentheses (3 occurrences).
- **BUG-15** (MED): `XmlSink` with `SaveMode::Append` previously truncated the existing file silently (data loss) — streaming a new root element into a well-formed document is not possible with `XMLWriter`. It now throws `SinkException` with a clear message.

### Added

- `SaveMode` support in `CsvSink` and `JsonSink` (previously only `XmlSink`). Resolves **BUG-14**: `CsvSink`'s docblock advertised a `saveMode:` parameter that did not exist on the constructor. `CsvSink` skips the header row when appending to existing content; `JsonSink` appends cleanly (JSONL has no structural wrapper).
- `tests/Integration/BufferingStageIntegrationTest.php` — 9 end-to-end tests for GroupBy/Sort through the pipeline, including BUG-11 regressions (integer-key preservation, `|`/`:` in key values) and chained GroupBy→Sort. Closes the integration-coverage gap that allowed the V4.1.0 buffering bug to ship.

### Changed

- `GroupByStage::groupRecords()` now returns `array<string, array{keyValues, records}>` instead of `array<string, DataRecord[]>`. Internal change; output records are unaffected except for the type-fidelity fix.

---

## [4.1.1] — 2026-03-08

### Critical Bug Fixes

- **BUG-01/BUG-02**: `BatchPipeline` now detects and finalizes `BufferingStage` instances (GroupByStage, SortStage) after source exhaustion. Previously, buffered records were never emitted — aggregated/sorted results were silently lost.
- **BUG-03**: `DataFlowServiceProvider` no longer registers a dead `DataFlow` binding (private constructor).
- **BUG-05**: `ValidateStage` (Fail policy) now uses `StageException::processingFailed()` instead of hard-coded `new StageException(msg, 'DF_5113')`. Error code DF_5113 removed.
- **BUG-08**: `HttpSource` docblock corrected (`dataExtractor` → `recordExtractor`).
- **BUG-09/BUG-10**: Dead `$index` variables removed from `FlatMapStage::expand()` and `CachedSource::generate()`.

### Added

- `Contract\BufferingStage` — new contract for stages that buffer all records and emit after source exhaustion. Implemented by `GroupByStage` and `SortStage` (ADR-009).
- `DeduplicateStage::byField(string $field)` — static factory for single-field deduplication.
- `DeduplicateStage::byFields(string ...$fields)` — static factory for composite-key deduplication.
- `BatchPipeline::finalizeBufferingStages()` — private method handling post-exhaustion finalization with downstream stage passthrough.
- `docs/adr/ADR-009-buffering-stage.md` — documents the BufferingStage architecture.

### Changed

- `GroupByStage` and `SortStage` now implement `BufferingStage` instead of `Stage`. Both `process()` methods return `StageResult::skip()` (was `::continue()`).
- `SortStage::getSorted()` renamed to `SortStage::finalize()` per `BufferingStage` contract.
- `PipelineRunnerProxy` docblock corrected — now accurately describes mutable proxy semantics (removed false P1 claim).

### Removed

- Error code `DF_5113` — `ValidateStage` now uses `DF_5111` via `StageException::processingFailed()`.
- Redundant `readonly` modifiers on properties in all `final readonly class` declarations (Spec V4.0 §3.1).
- All `@package`, `@author`, `@license` tags from individual source files (defined in `composer.json`).
- Stale AI generation artifact from `Contract\Aggregation.php`.

---

## [4.0.0] — 2026-03-04

### Architecture

Complete rewrite. DataFlow V4.0 is repositioned from a database-access CQRS layer (V3.1) to a **data pipeline orchestration engine** — the missing piece between `kariricode/processor-pipeline` (field-level) and full ETL orchestration.

ARFA 1.3 / Spec V4.0 compliance achieved.

### Added

**Core**
- `ImmutableRecord` — PHP 8.4 `readonly` implementation of `DataRecord`; all mutations return new instances
- `DataCursor` — generator-backed `\Iterator` enabling O(1) memory over arbitrarily large sources
- `StageResult` — immutable outcome value object with four static factories (`continue`, `skip`, `deadLetter`, `stop`)
- `PipelineResult` — immutable run summary with `successRate()`, `throughput()`, and `summary()`
- `PipelineDefinition` — immutable pipeline configuration value object

**Pipeline**
- `PipelineBuilder` — fluent immutable builder; each mutation returns a new instance
- `BatchPipeline` — synchronous executor supporting `Batch`, `Stream`, and `MicroBatch` modes

**Built-in Stages**
- `FilterStage` — predicate-based record filtering
- `MapStage` — payload transformation via closure
- `ValidateStage` — validation with configurable `ErrorPolicy`
- `EnrichStage` — merge external data into payload
- `DeduplicateStage` — fingerprint-based deduplication with bounded O(n) memory
- `TapStage` — side-effect observer that never mutates records

**Sources**
- `ArraySource` — in-memory array; `O(n)` memory; for testing and small datasets
- `GeneratorSource` — generator factory; `O(1)` memory; wraps any iterable
- `CsvSource` — streaming CSV/TSV with header mapping; `O(1)` memory
- `JsonSource` — JSONL (line-by-line) and JSON array file reader

**Sinks**
- `ArraySink` — collects records to in-memory array; exposes `payloads()`
- `NullSink` — discards all records; for profiling and dry-run
- `CsvSink` — streaming CSV file writer with auto-header row
- `JsonSink` — streaming JSONL file writer

**Resilience**
- `DeadLetterQueue` — bounded in-memory queue for failed records; `groupByReason()`
- `RetryStrategy` — exponential backoff with ±25% jitter; configurable retry class list
- `Checkpoint` — file-backed resumable pipeline state; survives process restarts

**Ecosystem Integration**
- `ProcessorPipelineBridge` — wraps `kariricode/processor-pipeline` as a `Stage`
- `CircuitBreakerBridge` — wraps any stage with circuit-breaker protection
- `ObservabilityBridge` — instruments any stage with `kariricode/observability` metrics

**Enums**
- `StageOutcome` — `Continue | Skip | DeadLetter | Stop`
- `PipelineMode` — `Batch | Stream | MicroBatch`
- `ErrorPolicy` — `Fail | Skip | DeadLetter`

**Exceptions** (error codes `DF_5100–DF_5131`)
- `DataFlowException`, `PipelineException`, `StageException`, `SourceException`, `SinkException`

**Entry Points**
- `DataFlow` façade with `pipeline()` static factory
- `PipelineRunnerProxy` — chainable builder with `run()` terminal

**Attributes**
- `#[DataPipeline]` — marks classes for auto-discovery
- `#[PipelineStage]` — marks stages for auto-registration

**Documentation**
- 4 ADRs covering key design decisions
- `SPEC-001` — full specification (15 sections, ARFA 1.3 matrix, error code registry)
- 13-section README with Quick Start, all APIs, ecosystem integration, custom component guides

### Removed (from V3.1)

The following V3.1 concepts were removed as they belong to other components:

- `Connection`, `ConnectionPool` — moved to a future `kariricode/database` package
- `QueryBuilder`, `CommandBus` — use `kariricode/processor-pipeline` attribute pipelines
- `Repository`, `Mapper` — use `kariricode/mapper` or `kariricode/orm`
- `Transaction` wrappers — database transactions are infrastructure, not pipeline concern

### Migration from V3.1

V4.0 is a **breaking change** with a different domain model. V3.1 had no stable public release; no migration path is provided.

---

## [3.1.0] — 2025-11-16

Initial implementation under ARFA 1.2 / Spec V3.2. CQRS database access layer with Connection, QueryBuilder, CommandBus, Repository, and Transaction adapters.

---

## [4.1.0] — 2026-03-06

### Added

**Schema Validation** (ADR-006)
- `PipelineSchema` — implicit pre-stage gate; coerces and validates records before stage 1
- `SchemaColumn` — per-column type, required, nullable, default, strict constraints
- `SchemaType` — pure enum: `Integer | Float | Boolean | String | DateTime | Any`
- `SchemaViolation` — immutable constraint failure with factory methods
- `PipelineBuilder::withSchema()` — attaches schema to any pipeline

**Field Transformation Stages**
- `SelectStage` — retain only declared fields; `SelectStage::fields('a', 'b')`
- `DropStage` — remove declared fields; `DropStage::fields('password', 'token')`
- `RenameStage` — rename by mapping; `RenameStage::map(['old' => 'new'])`
- `FlatMapStage` — 1-to-N record expansion; implements `ExpandingStage` contract
- `LimitStage` — stop pipeline after N records; issues `StageOutcome::Stop`
- `SortStage` — in-memory sort by field ascending or descending (O(N) buffer)
- `GroupByStage` — group by key fields + aggregate (O(N) buffer); factory methods `by()` / `byWith()`

**Aggregation Functions** (8 classes — ADR-007)
- `Count`, `Sum`, `Avg`, `Min`, `Max`, `First`, `Last`, `Collect`
- All implement `Contract\Aggregation` with `sourceField(): ?string` (replaces Reflection)

**New Sources**
- `XmlSource` — `XMLReader` streaming (O(1)); configurable record element
- `MergeSource` — chain N sources sequentially; `MergeSource::of(...$sources)`
- `HttpSource` — paginated REST API; page-based and cursor-based modes
- `CachedSource` — SIEVE-eviction cache decorator (ADR-008)

**New Sinks**
- `XmlSink` — `XMLWriter` streaming; configurable root/record elements
- `BranchSink` — first-match predicate routing; `validInvalid()` and `pairs()` factories (ADR-007)

**Lifecycle Events**
- `PipelineStarted`, `StageExecuted`, `RecordDeadLettered`, `PipelineCompleted`, `PipelineFailed`
- Emitted by `EventDispatcherBridge` (PSR-14)

**New Ecosystem Bridges** (ADR-008)
- `ValidatorBridge` — kariricode/validator rules as pipeline stage
- `SanitizerBridge` — kariricode/sanitizer rules as pipeline stage
- `TransformerBridge` — kariricode/transformer rules as pipeline stage
- `NormalizerBridge` — kariricode/normalizer bidirectional mode
- `MapperBridge` — kariricode/mapper hydration and extraction
- `LoggingBridge` — PSR-3 structured logging per stage execution
- `EventDispatcherBridge` — PSR-14 event dispatch + lifecycle events
- `RateLimiterBridge` — throttled source emission for paginated APIs

**New Contract**
- `ExpandingStage` — contract for 1-to-N stages; `expand(DataRecord): DataRecord[]`
- `Aggregation::sourceField(): ?string` — eliminates Reflection in GroupByStage

**Enums**
- `SaveMode` — `Overwrite | Append | IgnoreIfExists | ErrorIfExists`

**Documentation**
- `ADR-006` — Schema as implicit pre-stage gate
- `ADR-007` — BranchSink first-match routing + GroupByStage aggregation contract
- `ADR-008` — 12-bridge duck-typing taxonomy; zero circular dependencies
- `SPEC-001` updated to V4.1 (18 sections)
- README rewritten (15 sections, 5 Quick Start examples, bridge stacking guide)

### Changed

- `Aggregation` contract: added `sourceField(): ?string` — removes need for `ReflectionProperty` in `GroupByStage`
- `SchemaType`: converted from backed enum (`string`) to pure enum with `label(): string` method — Spec V4.0 E-003 compliance
- `Aggregations.php` (8 classes in one file) split into 8 individual files — Spec V4.0 one-class-per-file rule
- All 86 source files: ARFA 1.3 principle references added to class docblocks
- All 86 source files: `@since` tag added to class docblocks
- All 86 source files: C4 usage examples added to class docblocks
- All 99 section markers (src + tests) normalised to exactly 72 characters
- `composer.json`: bridge count corrected (8 → 12); 13 ecosystem packages in `suggest`

### Fixed

- `GroupByStage`: removed `ReflectionProperty` usage; now calls `Aggregation::sourceField()` via contract
- `SchemaViolation`: `->value` calls replaced with `->label()` after SchemaType pure enum conversion
- All docblocks: escaped `\$` sequences in examples corrected to `$`
