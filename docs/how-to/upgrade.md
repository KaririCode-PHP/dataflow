# Upgrade DataFlow

## Upgrading from 7.x to 8.0

Every failure is one final class whose private constructor fixes its code,
and every rule has its own named constructor (KaririCode Specification
4.8.1 §8.4, ADR-022). `catch` of an area (`StageException`,
`SourceException`, …), of `DataFlowException` or of a contract family keeps
working; code that builds or names a 7.x class changes:

| 7.x | 8.0 |
|-----|-----|
| `PipelineConfigurationException::missingSource()` / `missingSink()` | `MissingSourceException::forPipeline()` / `MissingSinkException::forPipeline()` |
| `PipelineConfigurationException::invalidBatchSize()` | `InvalidBatchSizeException::belowOne()` |
| `PipelineConfigurationException::alreadyRunning()` | `PipelineAlreadyRunningException::named()` |
| `PipelineConfigurationException::invalidConfiguration()` | a rule of `PipelineConfigurationException`, such as `flushIntervalBelowOne()` |
| `PipelineRuntimeException::checkpointFailed()` | `CheckpointFailedException::notPersisted()` |
| `PipelineRuntimeException::stageFailed()` | `StageFailedException::halted()`, still a `PipelineException` |
| `PipelineValidationException::recordRejected()` | `RecordRejectedException::bySource()` or `bySchema()` |
| `StageRuntimeException::processingFailed()` | `StageProcessingFailedException::onRecord()` |
| `StageValidationException::recordInvalid()`, DF_5111 | a rule of `InvalidRecordException`, DF_5113, such as `violations()` |
| `StageConfigurationException::invalidConfiguration()` | a rule of `StageConfigurationException`, such as `limitBelowOne()` |
| `SourceRuntimeException::openFailed()` | `SourceOpenFailedException::forSource()`, only in sources of your own: DataFlow does not raise it |
| `SourceRuntimeException::readError()` / `readFailed()` | `SourceReadFailedException::fromCause()`, or a rule such as `afterRow()` |
| `SourceNotFoundException::fileNotFound()` | `SourceFileNotFoundException::atPath()` |
| `SourceConfigurationException::invalidConfiguration()` / `cursorExhausted()` | a rule of `SourceConfigurationException` / `CursorExhaustedException::currentCalled()` |
| `SourceProtocolException::protocolError()` | a rule of `SourceProtocolException`, such as `statusNotOk()` |
| `SinkRuntimeException::writeFailed()` / `flushFailed()` | `SinkWriteFailedException::forSink()` / `SinkFlushFailedException::forSink()`, the second only in sinks of your own: DataFlow does not raise it |
| `SinkRuntimeException::ioFailed()`, DF_5131 | a rule of `SinkIoFailedException`, DF_5136, such as `shortWrite()` |
| `SinkValidationException::recordRejected()`, DF_5130 | a rule of `UnwritableRecordException`, DF_5135, such as `noRouteMatched()` |
| `SinkValidationException::unsupportedValue()` | `UnsupportedValueException::ofType()` |
| `SinkConfigurationException::invalidConfiguration()` / `notOpen()` | a rule of `SinkConfigurationException` / `SinkNotOpenException::named()` |
| `PolicyRouter::invalid($policy, $stage, $record, $reason)` | `PolicyRouter::invalid(policy: $policy, record: $record, error: $failure)`, with the `InvalidRecordException` of the rule |
| a message that repeats the cause, what a validator reported or a rejected value | the typed data of the failure (`$violations`, `$fields`, `$position`, `$status`, …) and `getPrevious()`; dead-letter reasons and the opt-in text of `LoggingBridge` still carry them |
| identifiers quoted `'name'` | quoted as JSON strings, `"name"` |

## Upgrading from 5.1 to 6.0

| 5.1 | 6.0 |
|-----|-----|
| `new RetryStrategy(…)`, `ExponentialBackoff` | any `RetryPolicy`, e.g. `BackoffRetryPolicy::default()` (kariricode/async-primitives) |
| a `RetryStrategy` retried every exception | with `BackoffRetryPolicy`, Validation, Configuration and state-guard failures are not retried |
| logger, dispatcher or cache "with the right methods" | a PSR-3 `LoggerInterface`, PSR-14 `EventDispatcherInterface`, PSR-16 `CacheInterface` |
| state guards in the `Runtime` family | `Configuration` family (never retried) |
| open circuit reported by `isOpen()` as a Validation failure | the breaker's `CallNotPermittedException` (Runtime, with `retryAfterSeconds`) wrapped as DF_5111 |
| `SourceException::fileNotFound()` and the other factories called on an area | the same factory on its final class: `SourceNotFoundException::fileNotFound()` (the Errors section lists each) |
| `SourceException::FILE_NOT_FOUND` and the other code constants | `DfCode::SourceFileNotFound->value`; `$e->errorCode` is the `DfCode` case |
| `DataFlowException`, `PipelineException`, `StageException`, `SourceException`, `SinkException` as classes | interfaces: `catch` and `instanceof` work as before, `new` and `extends` do not |
| every failure a `\RuntimeException` | the SPL parent follows the family: Configuration and Validation failures are `\LogicException`s (ADR-021) |
| `new ProcessorPipelineBridge($p, $ignored, 'name')` | `new ProcessorPipelineBridge($p, 'name')` |

## Upgrading from 5.0 to 5.1

| 5.0 | 5.1 |
|-----|-----|
| `new MapperBridge($mapper, Dto::class)` on array payloads | `ObjectNormalizerBridge::hydrate($normalizer, Row::class)` first; `MapperBridge` maps objects only |
| `new MapperBridge($mapper)` (extraction) | `ObjectNormalizerBridge::extract($normalizer)` |
| `get_class($e) === SourceException::class` | the class is a family leaf (`SourceNotFoundException`); use `instanceof` |
| `new SourceException(…)` | the area classes are abstract; use their factories |
| `kariricode/contract ^2.10` | `^2.11` (exception families, DI) |
| `DataFlowServiceProvider::bindings()` | also `register(BindableContainer)` / `boot()` |

## Upgrading from 4.x to 5.0

| 4.x | 5.0 |
|-----|-----|
| `new PipelineDefinition(source, stages, sink, mode: …, name: …)` | `new PipelineDefinition(source, stages, sink, new PipelineSettings(…))`, or the builder (unchanged) |
| `$definition->name` | `$definition->name()` |
| observer `onStart(PipelineDefinition $d)` | `onStart(RunContext $run)`; `onComplete`/`onFailure` also take `RunContext` |
| `->column('x', $t, required: false, default: $v)` | `->optional('x', $t, default: $v)` |
| `new CsvSource($p, hasHeaders: false, separator: ';')` | `new CsvSource($p, new CsvDialect(separator: ';', header: false))` |
| `new CsvSink($p, writeHeaders: …, saveMode: …)` | `new CsvSink($p, $saveMode, new CsvDialect(...), escapeFormulas: false)` |
| `new XmlSink($p, 'root', 'item', $mode)` | `new XmlSink($p, new XmlLayout('root', 'item'), $mode)` |
| `new HttpSource($url, $f, nextPageExtractor: …, headers: …)` | `new HttpSource($url, $f, HttpPagination::byPage(…), new HttpOptions(headers: …))` |
| `new RetryStrategy(baseDelayMs: …)`, `->execute()` | `new RetryStrategy(backoff: new ExponentialBackoff(…))`; the executor retries |
| `DataFlow::run($definition, $retry)` | `withRetry()` on the builder, then `DataFlow::run($definition)` |
| duck-typed rate limiter / circuit breaker | objects implementing `KaririCode\Contract\Resilience\*` |
| `new LoggingBridge($logger, $stage, 'name')` | `new LoggingBridge($logger, $stage)`; name and trace id come from the run |
| `EventDispatcherBridge::emitStarted()` & co. | `EventDispatcherObserver` |
| `write()` before `open()` → DF_5131 | DF_5134 (`StateGuard`), query `isOpen()` |
| HTTP status or invalid JSON → DF_5121 | DF_5125 (`Protocol`) |

## Upgrading from 4.1.x

4.1.x could not execute any pipeline (`BatchPipeline::run()` failed on its
first line), so the breaking changes below affect code that compiled but never
ran successfully:

- `getErrorCode(): string` was removed — use `getCode(): int`.
- `PipelineSchema::apply()` returns `SchemaResult` (`->record`, `->violations`,
  `->isValid()`), not an array.
- `PipelineResult::successRate()` now means *1 − dead letters / processed*.
- CSV sources and sinks default to RFC 4180 (`escape: ''`).
- `FlatMapStage::process()` throws; the executor uses `expand()`.
- `DeadLetterQueue::count()` includes records beyond capacity.
