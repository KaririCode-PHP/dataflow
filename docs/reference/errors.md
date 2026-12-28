# Error codes and exception families

`getCode()` returns the integer; every message starts with the bracketed code,
e.g. `[DF_5110] Stage "validate" failed.`. DataFlow owns the range
5100-5199 of the KaririCode ecosystem allocation.

```php
// illustrative — $pipeline comes from your application or an earlier example
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\StageFailedException;

try {
    $pipeline->run();
} catch (StageFailedException $e) {
    $failure = $e->getPrevious();                 // what the stage threw
    if ($failure instanceof InvalidRecordException) {
        $violations = $failure->violations;       // what the validator reported
    }
}
```

Every failure is one final class (KaririCode Specification 4.8.1 §8.4,
ADR-022) on the kariricode/exception base of one `kariricode/contract`
family (`Contract\Exception\Validation`, `NotFound`, `Configuration`,
`Protocol` or `Runtime`), so an edge maps it without knowing DataFlow. Its
private constructor fixes its `DfCode` case (`$e->errorCode`), `$e->kind`
(`ErrorKind`) refines the family, and each named constructor states one
rule. What varies is typed data on the failure, never text in the message:
no message repeats a value of a record, a dependency's text or what a
validator reported (E-047); the dependency's failure stays the previous
exception. State guards belong to `Configuration` and are never retried
(ADR-019, ADR-021). `catch (SourceException $e)` catches every source
failure, and a halt under the Fail policy (DF_5110) is a `PipelineException`.
Every state guard has a query that avoids it: `isRunning()`, `canBuild()`,
`valid()`, `isOpen()`.

| Code | Class | Kind | Named constructors |
|------|-------|------|--------------------|
| 5100 | `MissingSourceException` | Configuration | `forPipeline()` |
| 5101 | `MissingSinkException` | Configuration | `forPipeline()` |
| 5102 | `InvalidBatchSizeException` | Configuration | `belowOne()` |
| 5103 | `PipelineAlreadyRunningException` | StateGuard | `named()` |
| 5104 | `PipelineConfigurationException` | Configuration | `flushIntervalBelowOne()`, `deadLetterCapacityNegative()`, `observersNotAList()`, `stagesNotAList()`, `checkpointWithBufferingStage()`, `checkpointWithXmlSink()`, `invalidColumnDefault()`, `negativeRecordCounts()`, `malformedTraceId()` |
| 5105 | `CheckpointFailedException` | Runtime | `notPersisted()` |
| 5106 | `RecordRejectedException` | Validation | `bySource()`, `bySchema()` |
| 5110 | `StageFailedException` | Runtime | `halted()` |
| 5111 | `StageProcessingFailedException` | Runtime | `onRecord()` |
| 5112 | `StageConfigurationException` | Configuration | `undecoratable()`, `limitBelowOne()`, `capacityBelowOne()`, `noDeduplicationField()`, `expandOnly()`, `noGroupKey()`, `aggregationNotAnAggregation()`, `aggregationOutputsCollide()`, `validatorResultUnsupported()`, `circuitBreakerResultUnsupported()`, `mapperMethodMissing()`, `mapperTargetClassMissing()`, `mapperResultUnsupported()`, `normalizerMethodMissing()`, `denormalizerMissing()`, `objectNormalizerMissing()`, `normalizerResultUnsupported()`, `bridgeResultUnsupported()`, `processorMethodMissing()`, `sanitizerMethodMissing()`, `transformerMethodMissing()`, `validatorMethodMissing()`, `validatorResultUnreadable()` |
| 5113 | `InvalidRecordException` | Validation | `expansionNotRecords()`, `expanderNotIterable()`, `payloadNotAnArray()`, `payloadNotAnObject()`, `mapperNeedsAnObject()`, `renameWouldOverwrite()`, `violations()` |
| 5120 | `SourceOpenFailedException` | Runtime | `forSource()`, for a source of yours |
| 5121 | `SourceReadFailedException` | Runtime | `fromCause()`, `fileNotReadable()`, `fileNotOpened()`, `afterRow()`, `afterLine()`, `duplicateHeader()`, `notAnArray()`, `xmlNotOpened()`, `malformedXml()`, `xmlElementNotExpanded()`, `curlNotInitialised()`, `curlFailed()`, `requestFailed()`, `rateLimitExceeded()` |
| 5122 | `SourceFileNotFoundException` | NotFound | `atPath()` |
| 5123 | `SourceConfigurationException` | Configuration | `csvDialectInvalid()`, `timeoutBelowOne()`, `headerHasLineBreak()`, `paginationAmbiguous()`, `maxPagesBelowOne()`, `throttleOutOfRange()`, `ttlBelowOne()`, `cacheKeyNotDerivable()`, `skipRowsNegative()`, `factoryNotIterable()`, `schemeUnsupported()`, `hostNotAllowed()`, `xmlExtensionsMissing()` |
| 5124 | `CursorExhaustedException` | StateGuard | `currentCalled()` |
| 5125 | `SourceProtocolException` | Protocol | `paginationStalled()`, `cursorRepeated()`, `invalidJsonBody()`, `statusNotOk()` |
| 5130 | `SinkWriteFailedException` | Runtime | `forSink()` |
| 5131 | `SinkFlushFailedException` | Runtime | `forSink()`, for a sink of yours |
| 5132 | `SinkConfigurationException` | Configuration | `xmlLayoutNamesEmpty()`, `noRoute()`, `routeMalformed()`, `xmlWriterMissing()`, `appendUnsupported()`, `invalidRootElement()` |
| 5133 | `UnsupportedValueException` | Validation | `ofType()`, `notJsonEncodable()`, `notXmlCharacters()`, `arrayInAttribute()` |
| 5134 | `SinkNotOpenException` | StateGuard | `named()` |
| 5135 | `UnwritableRecordException` | Validation | `noRouteMatched()`, `payloadNotAnArray()`, `fieldsNotInHeader()`, `fieldNotWritable()`, `notJsonEncodable()`, `notXmlWritable()` |
| 5136 | `SinkIoFailedException` | Runtime | `fileExists()`, `fileNotOpened()`, `shortWrite()`, `documentNotFinished()`, `flushFailed()`, `rowNotWritten()`, `headerNotRead()` |

DataFlow itself never raises 5120 and 5131: they are for the `open()` of a source and the
`flush()` of a sink that you write. The sources of the library fail to open with 5121,
5122 or 5123, and its file sinks fail to flush with 5136. What your `open()` or `flush()`
throws leaves `run()` as it is, without a wrapper.
