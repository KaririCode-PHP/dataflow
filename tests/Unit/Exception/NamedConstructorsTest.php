<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Exception;

use KaririCode\DataFlow\Exception\CheckpointFailedException;
use KaririCode\DataFlow\Exception\CursorExhaustedException;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\InvalidBatchSizeException;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\MissingSinkException;
use KaririCode\DataFlow\Exception\MissingSourceException;
use KaririCode\DataFlow\Exception\PipelineAlreadyRunningException;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\RecordRejectedException;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkFlushFailedException;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\DataFlow\Exception\SinkWriteFailedException;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
use KaririCode\DataFlow\Exception\SourceOpenFailedException;
use KaririCode\DataFlow\Exception\SourceProtocolException;
use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Exception\UnsupportedValueException;
use KaririCode\DataFlow\Exception\UnwritableRecordException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every named constructor of every failure (ADR-022): the message it writes,
 * the data it keeps and the failure it keeps behind it. The arguments are
 * distinct, so a datum written to the wrong property, or not written, fails
 * its case; the messages are the fixed texts of the rules.
 */
#[CoversClass(CheckpointFailedException::class)]
#[CoversClass(CursorExhaustedException::class)]
#[CoversClass(InvalidBatchSizeException::class)]
#[CoversClass(InvalidRecordException::class)]
#[CoversClass(MissingSinkException::class)]
#[CoversClass(MissingSourceException::class)]
#[CoversClass(PipelineAlreadyRunningException::class)]
#[CoversClass(PipelineConfigurationException::class)]
#[CoversClass(RecordRejectedException::class)]
#[CoversClass(SinkConfigurationException::class)]
#[CoversClass(SinkFlushFailedException::class)]
#[CoversClass(SinkIoFailedException::class)]
#[CoversClass(SinkNotOpenException::class)]
#[CoversClass(SinkWriteFailedException::class)]
#[CoversClass(SourceConfigurationException::class)]
#[CoversClass(SourceFileNotFoundException::class)]
#[CoversClass(SourceOpenFailedException::class)]
#[CoversClass(SourceProtocolException::class)]
#[CoversClass(SourceReadFailedException::class)]
#[CoversClass(StageConfigurationException::class)]
#[CoversClass(StageFailedException::class)]
#[CoversClass(StageProcessingFailedException::class)]
#[CoversClass(UnsupportedValueException::class)]
#[CoversClass(UnwritableRecordException::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return array<string, array{\Closure(): DataFlowException, string, array<string, mixed>, bool}> */
    public static function namedConstructors(): array
    {
        return [
            'MissingSourceException::forPipeline' => [
                static fn(): DataFlowException => MissingSourceException::forPipeline(pipeline: 'pipeline-forPipeline'),
                '[DF_5100] Pipeline "pipeline-forPipeline" has no source configured.',
                ['pipeline' => 'pipeline-forPipeline'],
                false,
            ],
            'MissingSinkException::forPipeline' => [
                static fn(): DataFlowException => MissingSinkException::forPipeline(pipeline: 'pipeline-forPipeline'),
                '[DF_5101] Pipeline "pipeline-forPipeline" has no sink configured.',
                ['pipeline' => 'pipeline-forPipeline'],
                false,
            ],
            'InvalidBatchSizeException::belowOne' => [
                static fn(): DataFlowException => InvalidBatchSizeException::belowOne(size: 17),
                '[DF_5102] The batch size must be at least 1.',
                ['size' => 17],
                false,
            ],
            'PipelineAlreadyRunningException::named' => [
                static fn(): DataFlowException => PipelineAlreadyRunningException::named(pipeline: 'pipeline-named'),
                '[DF_5103] Pipeline "pipeline-named" is already running; run() is not re-entrant.',
                ['pipeline' => 'pipeline-named'],
                false,
            ],
            'PipelineConfigurationException::flushIntervalBelowOne' => [
                static fn(): DataFlowException => PipelineConfigurationException::flushIntervalBelowOne(subject: 'subject-flushIntervalBelowOne'),
                '[DF_5104] Pipeline "subject-flushIntervalBelowOne" misconfigured: the flush interval must be at least 1 ms.',
                ['subject' => 'subject-flushIntervalBelowOne', 'minimum' => 1],
                false,
            ],
            'PipelineConfigurationException::deadLetterCapacityNegative' => [
                static fn(): DataFlowException => PipelineConfigurationException::deadLetterCapacityNegative(subject: 'subject-deadLetterCapacityNegative'),
                '[DF_5104] Pipeline "subject-deadLetterCapacityNegative" misconfigured: the dead-letter capacity must be at least 0.',
                ['subject' => 'subject-deadLetterCapacityNegative', 'minimum' => 0],
                false,
            ],
            'PipelineConfigurationException::observersNotAList' => [
                static fn(): DataFlowException => PipelineConfigurationException::observersNotAList(subject: 'subject-observersNotAList'),
                '[DF_5104] Pipeline "subject-observersNotAList" misconfigured: observers must be a list of PipelineObserver instances.',
                ['subject' => 'subject-observersNotAList'],
                false,
            ],
            'PipelineConfigurationException::stagesNotAList' => [
                static fn(): DataFlowException => PipelineConfigurationException::stagesNotAList(subject: 'subject-stagesNotAList'),
                '[DF_5104] Pipeline "subject-stagesNotAList" misconfigured: stages must be a list of Stage instances.',
                ['subject' => 'subject-stagesNotAList'],
                false,
            ],
            'PipelineConfigurationException::checkpointWithBufferingStage' => [
                static fn(): DataFlowException => PipelineConfigurationException::checkpointWithBufferingStage(subject: 'subject-checkpointWithBufferingStage'),
                '[DF_5104] Pipeline "subject-checkpointWithBufferingStage" misconfigured: checkpointing cannot be combined with a BufferingStage (GroupBy/Sort): a resumed run would aggregate a partial dataset.',
                ['subject' => 'subject-checkpointWithBufferingStage'],
                false,
            ],
            'PipelineConfigurationException::checkpointWithXmlSink' => [
                static fn(): DataFlowException => PipelineConfigurationException::checkpointWithXmlSink(subject: 'subject-checkpointWithXmlSink'),
                '[DF_5104] Pipeline "subject-checkpointWithXmlSink" misconfigured: checkpointing cannot be combined with an XmlSink: a resumed run cannot append to an XML document. Write CSV or JSON Lines, or remove the checkpoint.',
                ['subject' => 'subject-checkpointWithXmlSink'],
                false,
            ],
            'PipelineConfigurationException::invalidColumnDefault' => [
                static fn(): DataFlowException => PipelineConfigurationException::invalidColumnDefault(column: 'column-invalidColumnDefault', type: 'type-invalidColumnDefault'),
                '[DF_5104] The default of schema column "column-invalidColumnDefault" is not a valid type-invalidColumnDefault.',
                ['subject' => 'schema', 'column' => 'column-invalidColumnDefault', 'type' => 'type-invalidColumnDefault'],
                false,
            ],
            'PipelineConfigurationException::negativeRecordCounts' => [
                static fn(): DataFlowException => PipelineConfigurationException::negativeRecordCounts(),
                '[DF_5104] Record counts must be at least 0.',
                ['subject' => 'result', 'minimum' => 0],
                false,
            ],
            'PipelineConfigurationException::malformedTraceId' => [
                static fn(): DataFlowException => PipelineConfigurationException::malformedTraceId(),
                '[DF_5104] A trace id is 32 lowercase hexadecimal characters and not all zeros (W3C Trace Context).',
                ['subject' => 'trace'],
                false,
            ],
            'CheckpointFailedException::notPersisted' => [
                static fn(): DataFlowException => CheckpointFailedException::notPersisted(path: 'path-notPersisted'),
                '[DF_5105] Checkpoint "path-notPersisted" could not be persisted: the write or the rename failed.',
                ['path' => 'path-notPersisted'],
                false,
            ],
            'RecordRejectedException::bySource' => [
                static fn(): DataFlowException => RecordRejectedException::bySource(sourceName: 'sourceName-bySource', recordIndex: 24, deadLetterReason: 'deadLetterReason-bySource'),
                '[DF_5106] Record #24 rejected by source "sourceName-bySource".',
                ['origin' => 'sourceName-bySource', 'recordIndex' => 24, 'deadLetterReason' => 'deadLetterReason-bySource'],
                false,
            ],
            'RecordRejectedException::bySchema' => [
                static fn(): DataFlowException => RecordRejectedException::bySchema(recordIndex: 17, fields: ['fields-one', 'fields-two']),
                '[DF_5106] Record #17 breaks the schema on "fields-one", "fields-two".',
                ['origin' => 'schema', 'recordIndex' => 17, 'fields' => ['fields-one', 'fields-two']],
                false,
            ],
            'StageFailedException::halted' => [
                static fn(): DataFlowException => StageFailedException::halted(stageName: 'stageName-halted', cause: new \RuntimeException('cause of halted')),
                '[DF_5110] Stage "stageName-halted" failed.',
                ['stageName' => 'stageName-halted'],
                true,
            ],
            'StageProcessingFailedException::onRecord' => [
                static fn(): DataFlowException => StageProcessingFailedException::onRecord(stageName: 'stageName-onRecord', recordIndex: 24, cause: new \RuntimeException('cause of onRecord')),
                '[DF_5111] Stage "stageName-onRecord" failed on record #24.',
                ['stageName' => 'stageName-onRecord', 'recordIndex' => 24],
                true,
            ],
            'StageConfigurationException::undecoratable' => [
                static fn(): DataFlowException => StageConfigurationException::undecoratable(decorator: 'decorator-undecoratable', stageName: 'stageName-undecoratable'),
                '[DF_5112] Stage "decorator-undecoratable" cannot decorate "stageName-undecoratable": buffering and expanding stages lose their capability behind a decorator and would drop records.',
                ['stageName' => 'stageName-undecoratable', 'decorator' => 'decorator-undecoratable'],
                false,
            ],
            'StageConfigurationException::limitBelowOne' => [
                static fn(): DataFlowException => StageConfigurationException::limitBelowOne(stageName: 'stageName-limitBelowOne'),
                '[DF_5112] Stage "stageName-limitBelowOne" misconfigured: the limit must be at least 1.',
                ['stageName' => 'stageName-limitBelowOne', 'minimum' => 1],
                false,
            ],
            'StageConfigurationException::capacityBelowOne' => [
                static fn(): DataFlowException => StageConfigurationException::capacityBelowOne(stageName: 'stageName-capacityBelowOne'),
                '[DF_5112] Stage "stageName-capacityBelowOne" misconfigured: the capacity must be at least 1.',
                ['stageName' => 'stageName-capacityBelowOne', 'minimum' => 1],
                false,
            ],
            'StageConfigurationException::noDeduplicationField' => [
                static fn(): DataFlowException => StageConfigurationException::noDeduplicationField(stageName: 'stageName-noDeduplicationField'),
                '[DF_5112] Stage "stageName-noDeduplicationField" misconfigured: at least one field is required.',
                ['stageName' => 'stageName-noDeduplicationField'],
                false,
            ],
            'StageConfigurationException::expandOnly' => [
                static fn(): DataFlowException => StageConfigurationException::expandOnly(stageName: 'stageName-expandOnly'),
                '[DF_5112] Stage "stageName-expandOnly" misconfigured: FlatMapStage emits N records per input and must be driven through expand() (BatchPipeline does this); process() would drop records.',
                ['stageName' => 'stageName-expandOnly'],
                false,
            ],
            'StageConfigurationException::noGroupKey' => [
                static fn(): DataFlowException => StageConfigurationException::noGroupKey(stageName: 'stageName-noGroupKey'),
                '[DF_5112] Stage "stageName-noGroupKey" misconfigured: at least one non-empty group key field is required.',
                ['stageName' => 'stageName-noGroupKey'],
                false,
            ],
            'StageConfigurationException::aggregationNotAnAggregation' => [
                static fn(): DataFlowException => StageConfigurationException::aggregationNotAnAggregation(stageName: 'stageName-aggregationNotAnAggregation'),
                '[DF_5112] Stage "stageName-aggregationNotAnAggregation" misconfigured: aggregations must implement Aggregation.',
                ['stageName' => 'stageName-aggregationNotAnAggregation'],
                false,
            ],
            'StageConfigurationException::aggregationOutputsCollide' => [
                static fn(): DataFlowException => StageConfigurationException::aggregationOutputsCollide(stageName: 'stageName-aggregationOutputsCollide', fields: ['fields-one', 'fields-two']),
                '[DF_5112] Stage "stageName-aggregationOutputsCollide" misconfigured: the aggregation output fields "fields-one", "fields-two" collide.',
                ['stageName' => 'stageName-aggregationOutputsCollide', 'fields' => ['fields-one', 'fields-two']],
                false,
            ],
            'StageConfigurationException::validatorResultUnsupported' => [
                static fn(): DataFlowException => StageConfigurationException::validatorResultUnsupported(stageName: 'stageName-validatorResultUnsupported', result: 1.5),
                '[DF_5112] Stage "stageName-validatorResultUnsupported" misconfigured: the validator must return bool, string or array.',
                ['stageName' => 'stageName-validatorResultUnsupported', 'returnedType' => 'float'],
                false,
            ],
            'StageConfigurationException::circuitBreakerResultUnsupported' => [
                static fn(): DataFlowException => StageConfigurationException::circuitBreakerResultUnsupported(stageName: 'stageName-circuitBreakerResultUnsupported', result: 1.5),
                '[DF_5112] Stage "stageName-circuitBreakerResultUnsupported" misconfigured: the circuit breaker must return the result of the guarded callable.',
                ['stageName' => 'stageName-circuitBreakerResultUnsupported', 'returnedType' => 'float'],
                false,
            ],
            'StageConfigurationException::mapperMethodMissing' => [
                static fn(): DataFlowException => StageConfigurationException::mapperMethodMissing(stageName: 'stageName-mapperMethodMissing'),
                '[DF_5112] Stage "stageName-mapperMethodMissing" misconfigured: the mapper must expose map(object $source, string $targetClass).',
                ['stageName' => 'stageName-mapperMethodMissing'],
                false,
            ],
            'StageConfigurationException::mapperTargetClassMissing' => [
                static fn(): DataFlowException => StageConfigurationException::mapperTargetClassMissing(stageName: 'stageName-mapperTargetClassMissing'),
                '[DF_5112] Stage "stageName-mapperTargetClassMissing" misconfigured: an existing target class is required; to turn objects into arrays use ObjectNormalizerBridge::extract().',
                ['stageName' => 'stageName-mapperTargetClassMissing'],
                false,
            ],
            'StageConfigurationException::mapperResultUnsupported' => [
                static fn(): DataFlowException => StageConfigurationException::mapperResultUnsupported(stageName: 'stageName-mapperResultUnsupported', result: 1.5),
                '[DF_5112] Stage "stageName-mapperResultUnsupported" misconfigured: map() must return the target class or a result exposing $target.',
                ['stageName' => 'stageName-mapperResultUnsupported', 'returnedType' => 'float'],
                false,
            ],
            'StageConfigurationException::normalizerMethodMissing' => [
                static fn(): DataFlowException => StageConfigurationException::normalizerMethodMissing(stageName: 'stageName-normalizerMethodMissing', method: 'method-normalizerMethodMissing'),
                '[DF_5112] Stage "stageName-normalizerMethodMissing" misconfigured: the normalizer must expose method-normalizerMethodMissing(array $data, array $rules).',
                ['stageName' => 'stageName-normalizerMethodMissing'],
                false,
            ],
            'StageConfigurationException::denormalizerMissing' => [
                static fn(): DataFlowException => StageConfigurationException::denormalizerMissing(stageName: 'stageName-denormalizerMissing'),
                '[DF_5112] Stage "stageName-denormalizerMissing" misconfigured: the normalizer must expose denormalize(array $data, string $class), and the class must exist.',
                ['stageName' => 'stageName-denormalizerMissing'],
                false,
            ],
            'StageConfigurationException::objectNormalizerMissing' => [
                static fn(): DataFlowException => StageConfigurationException::objectNormalizerMissing(stageName: 'stageName-objectNormalizerMissing'),
                '[DF_5112] Stage "stageName-objectNormalizerMissing" misconfigured: the normalizer must expose normalize(object $object).',
                ['stageName' => 'stageName-objectNormalizerMissing'],
                false,
            ],
            'StageConfigurationException::normalizerResultUnsupported' => [
                static fn(): DataFlowException => StageConfigurationException::normalizerResultUnsupported(stageName: 'stageName-normalizerResultUnsupported', result: 1.5),
                '[DF_5112] Stage "stageName-normalizerResultUnsupported" misconfigured: the normalizer must return an array from extract() and an object of the class from hydrate().',
                ['stageName' => 'stageName-normalizerResultUnsupported', 'returnedType' => 'float'],
                false,
            ],
            'StageConfigurationException::bridgeResultUnsupported' => [
                static fn(): DataFlowException => StageConfigurationException::bridgeResultUnsupported(stageName: 'stageName-bridgeResultUnsupported', method: 'method-bridgeResultUnsupported', field: 'field-bridgeResultUnsupported', result: 1.5),
                '[DF_5112] Stage "stageName-bridgeResultUnsupported" misconfigured: method-bridgeResultUnsupported() must return an array or a result exposing $field-bridgeResultUnsupported.',
                ['stageName' => 'stageName-bridgeResultUnsupported', 'returnedType' => 'float'],
                false,
            ],
            'StageConfigurationException::processorMethodMissing' => [
                static fn(): DataFlowException => StageConfigurationException::processorMethodMissing(stageName: 'stageName-processorMethodMissing'),
                '[DF_5112] Stage "stageName-processorMethodMissing" misconfigured: the processor must expose process(mixed $input): mixed.',
                ['stageName' => 'stageName-processorMethodMissing'],
                false,
            ],
            'StageConfigurationException::sanitizerMethodMissing' => [
                static fn(): DataFlowException => StageConfigurationException::sanitizerMethodMissing(stageName: 'stageName-sanitizerMethodMissing'),
                '[DF_5112] Stage "stageName-sanitizerMethodMissing" misconfigured: the sanitizer must expose sanitize(array $data, array $rules).',
                ['stageName' => 'stageName-sanitizerMethodMissing'],
                false,
            ],
            'StageConfigurationException::transformerMethodMissing' => [
                static fn(): DataFlowException => StageConfigurationException::transformerMethodMissing(stageName: 'stageName-transformerMethodMissing'),
                '[DF_5112] Stage "stageName-transformerMethodMissing" misconfigured: the transformer must expose transform(array $data, array $rules).',
                ['stageName' => 'stageName-transformerMethodMissing'],
                false,
            ],
            'StageConfigurationException::validatorMethodMissing' => [
                static fn(): DataFlowException => StageConfigurationException::validatorMethodMissing(stageName: 'stageName-validatorMethodMissing'),
                '[DF_5112] Stage "stageName-validatorMethodMissing" misconfigured: the validator must expose validate(array $data, array $rules).',
                ['stageName' => 'stageName-validatorMethodMissing'],
                false,
            ],
            'StageConfigurationException::validatorResultUnreadable' => [
                static fn(): DataFlowException => StageConfigurationException::validatorResultUnreadable(stageName: 'stageName-validatorResultUnreadable', result: 1.5),
                '[DF_5112] Stage "stageName-validatorResultUnreadable" misconfigured: validate() must return a result exposing $isValid or isValid().',
                ['stageName' => 'stageName-validatorResultUnreadable', 'returnedType' => 'float'],
                false,
            ],
            'InvalidRecordException::expansionNotRecords' => [
                static fn(): DataFlowException => InvalidRecordException::expansionNotRecords(stageName: 'stageName-expansionNotRecords', recordIndex: 24),
                '[DF_5113] Stage "stageName-expansionNotRecords" rejected record #24: expand() must return DataRecord instances.',
                ['stageName' => 'stageName-expansionNotRecords', 'recordIndex' => 24],
                false,
            ],
            'InvalidRecordException::expanderNotIterable' => [
                static fn(): DataFlowException => InvalidRecordException::expanderNotIterable(stageName: 'stageName-expanderNotIterable', recordIndex: 24, payloads: 1.5),
                '[DF_5113] Stage "stageName-expanderNotIterable" rejected record #24: the expander must return an iterable.',
                ['stageName' => 'stageName-expanderNotIterable', 'recordIndex' => 24, 'payloadType' => 'float'],
                false,
            ],
            'InvalidRecordException::payloadNotAnArray' => [
                static fn(): DataFlowException => InvalidRecordException::payloadNotAnArray(stageName: 'stageName-payloadNotAnArray', recordIndex: 24, payload: 1.5),
                '[DF_5113] Stage "stageName-payloadNotAnArray" rejected record #24: the payload must be an array.',
                ['stageName' => 'stageName-payloadNotAnArray', 'recordIndex' => 24, 'payloadType' => 'float'],
                false,
            ],
            'InvalidRecordException::payloadNotAnObject' => [
                static fn(): DataFlowException => InvalidRecordException::payloadNotAnObject(stageName: 'stageName-payloadNotAnObject', recordIndex: 24, payload: 1.5),
                '[DF_5113] Stage "stageName-payloadNotAnObject" rejected record #24: the payload must be an object.',
                ['stageName' => 'stageName-payloadNotAnObject', 'recordIndex' => 24, 'payloadType' => 'float'],
                false,
            ],
            'InvalidRecordException::mapperNeedsAnObject' => [
                static fn(): DataFlowException => InvalidRecordException::mapperNeedsAnObject(stageName: 'stageName-mapperNeedsAnObject', recordIndex: 24, payload: 1.5),
                '[DF_5113] Stage "stageName-mapperNeedsAnObject" rejected record #24: map() takes an object payload; hydrate rows with ObjectNormalizerBridge::hydrate() first.',
                ['stageName' => 'stageName-mapperNeedsAnObject', 'recordIndex' => 24, 'payloadType' => 'float'],
                false,
            ],
            'InvalidRecordException::renameWouldOverwrite' => [
                static fn(): DataFlowException => InvalidRecordException::renameWouldOverwrite(stageName: 'stageName-renameWouldOverwrite', recordIndex: 24, field: 'field-renameWouldOverwrite'),
                '[DF_5113] Stage "stageName-renameWouldOverwrite" rejected record #24: renaming would overwrite the field "field-renameWouldOverwrite".',
                ['stageName' => 'stageName-renameWouldOverwrite', 'recordIndex' => 24, 'field' => 'field-renameWouldOverwrite'],
                false,
            ],
            'InvalidRecordException::violations' => [
                static fn(): DataFlowException => InvalidRecordException::violations(stageName: 'stageName-violations', recordIndex: 24, violations: ['violations-one', 'violations-two']),
                '[DF_5113] Stage "stageName-violations" rejected record #24: the record breaks the rules of the validator.',
                ['stageName' => 'stageName-violations', 'recordIndex' => 24, 'violations' => ['violations-one', 'violations-two']],
                false,
            ],
            'SourceOpenFailedException::forSource' => [
                static fn(): DataFlowException => SourceOpenFailedException::forSource(sourceName: 'sourceName-forSource', cause: new \RuntimeException('cause of forSource')),
                '[DF_5120] Source "sourceName-forSource" failed to open.',
                ['sourceName' => 'sourceName-forSource'],
                true,
            ],
            'SourceReadFailedException::fromCause' => [
                static fn(): DataFlowException => SourceReadFailedException::fromCause(sourceName: 'sourceName-fromCause', cause: new \RuntimeException('cause of fromCause')),
                '[DF_5121] Source "sourceName-fromCause" read error: the reader failed.',
                ['sourceName' => 'sourceName-fromCause'],
                true,
            ],
            'SourceReadFailedException::fileNotReadable' => [
                static fn(): DataFlowException => SourceReadFailedException::fileNotReadable(sourceName: 'sourceName-fileNotReadable'),
                '[DF_5121] Source "sourceName-fileNotReadable" read error: the file is not readable.',
                ['sourceName' => 'sourceName-fileNotReadable'],
                false,
            ],
            'SourceReadFailedException::fileNotOpened' => [
                static fn(): DataFlowException => SourceReadFailedException::fileNotOpened(sourceName: 'sourceName-fileNotOpened'),
                '[DF_5121] Source "sourceName-fileNotOpened" read error: the file cannot be opened.',
                ['sourceName' => 'sourceName-fileNotOpened'],
                false,
            ],
            'SourceReadFailedException::afterRow' => [
                static fn(): DataFlowException => SourceReadFailedException::afterRow(sourceName: 'sourceName-afterRow', row: 24),
                '[DF_5121] Source "sourceName-afterRow" read error: reading failed after row 24.',
                ['sourceName' => 'sourceName-afterRow', 'position' => 24],
                false,
            ],
            'SourceReadFailedException::afterLine' => [
                static fn(): DataFlowException => SourceReadFailedException::afterLine(sourceName: 'sourceName-afterLine', line: 24),
                '[DF_5121] Source "sourceName-afterLine" read error: reading failed after line 24.',
                ['sourceName' => 'sourceName-afterLine', 'position' => 24],
                false,
            ],
            'SourceReadFailedException::duplicateHeader' => [
                static fn(): DataFlowException => SourceReadFailedException::duplicateHeader(sourceName: 'sourceName-duplicateHeader', columns: ['columns-one', 'columns-two']),
                '[DF_5121] Source "sourceName-duplicateHeader" read error: the header repeats a column.',
                ['sourceName' => 'sourceName-duplicateHeader', 'columns' => ['columns-one', 'columns-two']],
                false,
            ],
            'SourceReadFailedException::notAnArray' => [
                static fn(): DataFlowException => SourceReadFailedException::notAnArray(sourceName: 'sourceName-notAnArray', document: 1.5),
                '[DF_5121] Source "sourceName-notAnArray" read error: arrayMode requires a JSON array at the root.',
                ['sourceName' => 'sourceName-notAnArray', 'documentType' => 'float'],
                false,
            ],
            'SourceReadFailedException::xmlNotOpened' => [
                static fn(): DataFlowException => SourceReadFailedException::xmlNotOpened(sourceName: 'sourceName-xmlNotOpened'),
                '[DF_5121] Source "sourceName-xmlNotOpened" read error: XMLReader could not open the file.',
                ['sourceName' => 'sourceName-xmlNotOpened'],
                false,
            ],
            'SourceReadFailedException::malformedXml' => [
                static fn(): DataFlowException => SourceReadFailedException::malformedXml(sourceName: 'sourceName-malformedXml', line: 24),
                '[DF_5121] Source "sourceName-malformedXml" read error: the XML is not well formed at line 24.',
                ['sourceName' => 'sourceName-malformedXml', 'position' => 24],
                false,
            ],
            'SourceReadFailedException::xmlElementNotExpanded' => [
                static fn(): DataFlowException => SourceReadFailedException::xmlElementNotExpanded(sourceName: 'sourceName-xmlElementNotExpanded', line: 24),
                '[DF_5121] Source "sourceName-xmlElementNotExpanded" read error: an element could not be expanded.',
                ['sourceName' => 'sourceName-xmlElementNotExpanded', 'position' => 24],
                false,
            ],
            'SourceReadFailedException::curlNotInitialised' => [
                static fn(): DataFlowException => SourceReadFailedException::curlNotInitialised(sourceName: 'sourceName-curlNotInitialised'),
                '[DF_5121] Source "sourceName-curlNotInitialised" read error: cURL could not be initialised.',
                ['sourceName' => 'sourceName-curlNotInitialised'],
                false,
            ],
            'SourceReadFailedException::curlFailed' => [
                static fn(): DataFlowException => SourceReadFailedException::curlFailed(sourceName: 'sourceName-curlFailed', curlError: 24),
                '[DF_5121] Source "sourceName-curlFailed" read error: the cURL transfer failed with error 24.',
                ['sourceName' => 'sourceName-curlFailed', 'curlError' => 24],
                false,
            ],
            'SourceReadFailedException::requestFailed' => [
                static fn(): DataFlowException => SourceReadFailedException::requestFailed(sourceName: 'sourceName-requestFailed'),
                '[DF_5121] Source "sourceName-requestFailed" read error: the request failed.',
                ['sourceName' => 'sourceName-requestFailed'],
                false,
            ],
            'SourceReadFailedException::rateLimitExceeded' => [
                static fn(): DataFlowException => SourceReadFailedException::rateLimitExceeded(sourceName: 'sourceName-rateLimitExceeded', waitedSeconds: 24),
                '[DF_5121] Source "sourceName-rateLimitExceeded" read error: the rate limit held after a wait of 24 s.',
                ['sourceName' => 'sourceName-rateLimitExceeded', 'waitedSeconds' => 24],
                false,
            ],
            'SourceFileNotFoundException::atPath' => [
                static fn(): DataFlowException => SourceFileNotFoundException::atPath(path: 'path-atPath'),
                '[DF_5122] The source file "path-atPath" does not exist.',
                ['path' => 'path-atPath'],
                false,
            ],
            'SourceConfigurationException::csvDialectInvalid' => [
                static fn(): DataFlowException => SourceConfigurationException::csvDialectInvalid(),
                '[DF_5123] The CSV dialect is invalid: separator and enclosure must be distinct single bytes; escape must be empty or one byte.',
                ['subject' => 'csv'],
                false,
            ],
            'SourceConfigurationException::timeoutBelowOne' => [
                static fn(): DataFlowException => SourceConfigurationException::timeoutBelowOne(),
                '[DF_5123] The HTTP options are invalid: timeoutSeconds must be at least 1.',
                ['subject' => 'http', 'minimum' => 1],
                false,
            ],
            'SourceConfigurationException::headerHasLineBreak' => [
                static fn(): DataFlowException => SourceConfigurationException::headerHasLineBreak(),
                '[DF_5123] The HTTP options are invalid: header names and values must not contain CR or LF.',
                ['subject' => 'http'],
                false,
            ],
            'SourceConfigurationException::paginationAmbiguous' => [
                static fn(): DataFlowException => SourceConfigurationException::paginationAmbiguous(),
                '[DF_5123] The HTTP pagination is invalid: choose page-number or cursor pagination, not both.',
                ['subject' => 'http'],
                false,
            ],
            'SourceConfigurationException::maxPagesBelowOne' => [
                static fn(): DataFlowException => SourceConfigurationException::maxPagesBelowOne(),
                '[DF_5123] The HTTP pagination is invalid: maxPages must be at least 1.',
                ['subject' => 'http', 'minimum' => 1],
                false,
            ],
            'SourceConfigurationException::throttleOutOfRange' => [
                static fn(): DataFlowException => SourceConfigurationException::throttleOutOfRange(),
                '[DF_5123] The throttle policy is invalid: cost must be at least 1 and maxWaitSeconds at least 0.',
                ['subject' => 'throttle'],
                false,
            ],
            'SourceConfigurationException::ttlBelowOne' => [
                static fn(): DataFlowException => SourceConfigurationException::ttlBelowOne(sourceName: 'sourceName-ttlBelowOne'),
                '[DF_5123] Source "sourceName-ttlBelowOne" misconfigured: the ttl must be at least 1 second.',
                ['subject' => 'sourceName-ttlBelowOne', 'minimum' => 1],
                false,
            ],
            'SourceConfigurationException::cacheKeyNotDerivable' => [
                static fn(): DataFlowException => SourceConfigurationException::cacheKeyNotDerivable(sourceName: 'sourceName-cacheKeyNotDerivable'),
                '[DF_5123] Source "sourceName-cacheKeyNotDerivable" misconfigured: cannot derive a cache key from a source holding closures or resources; pass $cacheKey explicitly.',
                ['subject' => 'sourceName-cacheKeyNotDerivable'],
                false,
            ],
            'SourceConfigurationException::skipRowsNegative' => [
                static fn(): DataFlowException => SourceConfigurationException::skipRowsNegative(sourceName: 'sourceName-skipRowsNegative'),
                '[DF_5123] Source "sourceName-skipRowsNegative" misconfigured: skipRows must be at least 0.',
                ['subject' => 'sourceName-skipRowsNegative', 'minimum' => 0],
                false,
            ],
            'SourceConfigurationException::factoryNotIterable' => [
                static fn(): DataFlowException => SourceConfigurationException::factoryNotIterable(sourceName: 'sourceName-factoryNotIterable', produced: 1.5),
                '[DF_5123] Source "sourceName-factoryNotIterable" misconfigured: the factory must return an iterable.',
                ['subject' => 'sourceName-factoryNotIterable', 'producedType' => 'float'],
                false,
            ],
            'SourceConfigurationException::schemeUnsupported' => [
                static fn(): DataFlowException => SourceConfigurationException::schemeUnsupported(sourceName: 'sourceName-schemeUnsupported'),
                '[DF_5123] Source "sourceName-schemeUnsupported" misconfigured: only http:// and https:// URLs are supported.',
                ['subject' => 'sourceName-schemeUnsupported'],
                false,
            ],
            'SourceConfigurationException::hostNotAllowed' => [
                static fn(): DataFlowException => SourceConfigurationException::hostNotAllowed(sourceName: 'sourceName-hostNotAllowed'),
                '[DF_5123] Source "sourceName-hostNotAllowed" misconfigured: the host is not in HttpOptions::$allowedHosts.',
                ['subject' => 'sourceName-hostNotAllowed'],
                false,
            ],
            'SourceConfigurationException::xmlExtensionsMissing' => [
                static fn(): DataFlowException => SourceConfigurationException::xmlExtensionsMissing(sourceName: 'sourceName-xmlExtensionsMissing'),
                '[DF_5123] Source "sourceName-xmlExtensionsMissing" misconfigured: ext-xmlreader and ext-dom are required.',
                ['subject' => 'sourceName-xmlExtensionsMissing'],
                false,
            ],
            'CursorExhaustedException::currentCalled' => [
                static fn(): DataFlowException => CursorExhaustedException::currentCalled(),
                '[DF_5124] current() called on an exhausted cursor; check valid() first.',
                [],
                false,
            ],
            'SourceProtocolException::paginationStalled' => [
                static fn(): DataFlowException => SourceProtocolException::paginationStalled(sourceName: 'sourceName-paginationStalled', page: 24),
                '[DF_5125] Source "sourceName-paginationStalled" protocol error: the pagination did not advance past page 24.',
                ['sourceName' => 'sourceName-paginationStalled', 'page' => 24],
                false,
            ],
            'SourceProtocolException::cursorRepeated' => [
                static fn(): DataFlowException => SourceProtocolException::cursorRepeated(sourceName: 'sourceName-cursorRepeated'),
                '[DF_5125] Source "sourceName-cursorRepeated" protocol error: the pagination cursor repeated.',
                ['sourceName' => 'sourceName-cursorRepeated'],
                false,
            ],
            'SourceProtocolException::invalidJsonBody' => [
                static fn(): DataFlowException => SourceProtocolException::invalidJsonBody(sourceName: 'sourceName-invalidJsonBody', previous: new \RuntimeException('cause of invalidJsonBody')),
                '[DF_5125] Source "sourceName-invalidJsonBody" protocol error: the body is not valid JSON.',
                ['sourceName' => 'sourceName-invalidJsonBody'],
                true,
            ],
            'SourceProtocolException::statusNotOk' => [
                static fn(): DataFlowException => SourceProtocolException::statusNotOk(sourceName: 'sourceName-statusNotOk', status: 24),
                '[DF_5125] Source "sourceName-statusNotOk" protocol error: the server answered HTTP 24.',
                ['sourceName' => 'sourceName-statusNotOk', 'status' => 24],
                false,
            ],
            'SinkWriteFailedException::forSink' => [
                static fn(): DataFlowException => SinkWriteFailedException::forSink(sinkName: 'sinkName-forSink', cause: new \RuntimeException('cause of forSink')),
                '[DF_5130] Sink "sinkName-forSink" write failed.',
                ['sinkName' => 'sinkName-forSink'],
                true,
            ],
            'SinkFlushFailedException::forSink' => [
                static fn(): DataFlowException => SinkFlushFailedException::forSink(sinkName: 'sinkName-forSink', cause: new \RuntimeException('cause of forSink')),
                '[DF_5131] Sink "sinkName-forSink" flush failed.',
                ['sinkName' => 'sinkName-forSink'],
                true,
            ],
            'SinkIoFailedException::fileExists' => [
                static fn(): DataFlowException => SinkIoFailedException::fileExists(sinkName: 'sinkName-fileExists'),
                '[DF_5136] Sink "sinkName-fileExists" I/O failed: the file already exists and SaveMode::ErrorIfExists is set.',
                ['sinkName' => 'sinkName-fileExists'],
                false,
            ],
            'SinkIoFailedException::fileNotOpened' => [
                static fn(): DataFlowException => SinkIoFailedException::fileNotOpened(sinkName: 'sinkName-fileNotOpened'),
                '[DF_5136] Sink "sinkName-fileNotOpened" I/O failed: the file cannot be opened for writing.',
                ['sinkName' => 'sinkName-fileNotOpened'],
                false,
            ],
            'SinkIoFailedException::shortWrite' => [
                static fn(): DataFlowException => SinkIoFailedException::shortWrite(sinkName: 'sinkName-shortWrite'),
                '[DF_5136] Sink "sinkName-shortWrite" I/O failed: a short write (disk full or stream closed).',
                ['sinkName' => 'sinkName-shortWrite'],
                false,
            ],
            'SinkIoFailedException::documentNotFinished' => [
                static fn(): DataFlowException => SinkIoFailedException::documentNotFinished(sinkName: 'sinkName-documentNotFinished'),
                '[DF_5136] Sink "sinkName-documentNotFinished" I/O failed: the document could not be finished.',
                ['sinkName' => 'sinkName-documentNotFinished'],
                false,
            ],
            'SinkIoFailedException::flushFailed' => [
                static fn(): DataFlowException => SinkIoFailedException::flushFailed(sinkName: 'sinkName-flushFailed'),
                '[DF_5136] Sink "sinkName-flushFailed" I/O failed: fflush() failed.',
                ['sinkName' => 'sinkName-flushFailed'],
                false,
            ],
            'SinkIoFailedException::rowNotWritten' => [
                static fn(): DataFlowException => SinkIoFailedException::rowNotWritten(sinkName: 'sinkName-rowNotWritten'),
                '[DF_5136] Sink "sinkName-rowNotWritten" I/O failed: fputcsv() failed.',
                ['sinkName' => 'sinkName-rowNotWritten'],
                false,
            ],
            'SinkIoFailedException::headerNotRead' => [
                static fn(): DataFlowException => SinkIoFailedException::headerNotRead(sinkName: 'sinkName-headerNotRead'),
                '[DF_5136] Sink "sinkName-headerNotRead" I/O failed: the header of the existing file cannot be read for append.',
                ['sinkName' => 'sinkName-headerNotRead'],
                false,
            ],
            'SinkConfigurationException::xmlLayoutNamesEmpty' => [
                static fn(): DataFlowException => SinkConfigurationException::xmlLayoutNamesEmpty(),
                '[DF_5132] The XML layout is invalid: root and record element names must not be empty.',
                ['subject' => 'xml'],
                false,
            ],
            'SinkConfigurationException::noRoute' => [
                static fn(): DataFlowException => SinkConfigurationException::noRoute(),
                '[DF_5132] The branch sink is misconfigured: at least one route is required.',
                ['subject' => 'branch'],
                false,
            ],
            'SinkConfigurationException::routeMalformed' => [
                static fn(): DataFlowException => SinkConfigurationException::routeMalformed(position: 17),
                '[DF_5132] The branch sink is misconfigured: pair #17 must be [callable, Sink].',
                ['subject' => 'branch', 'position' => 17],
                false,
            ],
            'SinkConfigurationException::xmlWriterMissing' => [
                static fn(): DataFlowException => SinkConfigurationException::xmlWriterMissing(sinkName: 'sinkName-xmlWriterMissing'),
                '[DF_5132] Sink "sinkName-xmlWriterMissing" misconfigured: ext-xmlwriter is required.',
                ['subject' => 'sinkName-xmlWriterMissing'],
                false,
            ],
            'SinkConfigurationException::appendUnsupported' => [
                static fn(): DataFlowException => SinkConfigurationException::appendUnsupported(sinkName: 'sinkName-appendUnsupported'),
                '[DF_5132] Sink "sinkName-appendUnsupported" misconfigured: SaveMode::Append is not supported; use Overwrite or write a new file and merge externally.',
                ['subject' => 'sinkName-appendUnsupported'],
                false,
            ],
            'SinkConfigurationException::invalidRootElement' => [
                static fn(): DataFlowException => SinkConfigurationException::invalidRootElement(sinkName: 'sinkName-invalidRootElement', previous: new \RuntimeException('cause of invalidRootElement')),
                '[DF_5132] Sink "sinkName-invalidRootElement" misconfigured: the root element name is not a valid XML name.',
                ['subject' => 'sinkName-invalidRootElement'],
                true,
            ],
            'UnsupportedValueException::ofType' => [
                static fn(): DataFlowException => UnsupportedValueException::ofType(type: 'type-ofType'),
                '[DF_5133] A value of type type-ofType cannot be represented as text.',
                ['type' => 'type-ofType'],
                false,
            ],
            'UnsupportedValueException::notJsonEncodable' => [
                static fn(): DataFlowException => UnsupportedValueException::notJsonEncodable(previous: new \RuntimeException('cause of notJsonEncodable')),
                '[DF_5133] An array that is not JSON-encodable cannot be represented as text.',
                ['type' => 'array'],
                true,
            ],
            'UnsupportedValueException::notXmlCharacters' => [
                static fn(): DataFlowException => UnsupportedValueException::notXmlCharacters(),
                '[DF_5133] A text with a character that XML 1.0 excludes, or one that is not UTF-8, cannot be written as XML.',
                ['type' => 'string'],
                false,
            ],
            'UnsupportedValueException::arrayInAttribute' => [
                static fn(): DataFlowException => UnsupportedValueException::arrayInAttribute(attribute: 'attribute-arrayInAttribute'),
                '[DF_5133] An array cannot be written as the XML attribute "attribute-arrayInAttribute".',
                ['type' => 'array', 'attribute' => 'attribute-arrayInAttribute'],
                false,
            ],
            'SinkNotOpenException::named' => [
                static fn(): DataFlowException => SinkNotOpenException::named(sinkName: 'sinkName-named'),
                '[DF_5134] Sink "sinkName-named" is not open; call open() first (see isOpen()).',
                ['sinkName' => 'sinkName-named'],
                false,
            ],
            'UnwritableRecordException::noRouteMatched' => [
                static fn(): DataFlowException => UnwritableRecordException::noRouteMatched(sinkName: 'sinkName-noRouteMatched', recordIndex: 24),
                '[DF_5135] Sink "sinkName-noRouteMatched" cannot write record #24: no branch predicate matched and no fallback route is configured.',
                ['sinkName' => 'sinkName-noRouteMatched', 'recordIndex' => 24],
                false,
            ],
            'UnwritableRecordException::payloadNotAnArray' => [
                static fn(): DataFlowException => UnwritableRecordException::payloadNotAnArray(sinkName: 'sinkName-payloadNotAnArray', recordIndex: 24, payload: 1.5),
                '[DF_5135] Sink "sinkName-payloadNotAnArray" cannot write record #24: the payload must be an array.',
                ['sinkName' => 'sinkName-payloadNotAnArray', 'recordIndex' => 24, 'payloadType' => 'float'],
                false,
            ],
            'UnwritableRecordException::fieldsNotInHeader' => [
                static fn(): DataFlowException => UnwritableRecordException::fieldsNotInHeader(sinkName: 'sinkName-fieldsNotInHeader', recordIndex: 24, fields: ['fields-one', 'fields-two']),
                '[DF_5135] Sink "sinkName-fieldsNotInHeader" cannot write record #24: the record has fields that are not in the CSV header.',
                ['sinkName' => 'sinkName-fieldsNotInHeader', 'recordIndex' => 24, 'fields' => ['fields-one', 'fields-two']],
                false,
            ],
            'UnwritableRecordException::fieldNotWritable' => [
                static fn(): DataFlowException => UnwritableRecordException::fieldNotWritable(sinkName: 'sinkName-fieldNotWritable', recordIndex: 24, field: 'field-fieldNotWritable', previous: new \RuntimeException('cause of fieldNotWritable')),
                '[DF_5135] Sink "sinkName-fieldNotWritable" cannot write record #24: a field cannot be written as text.',
                ['sinkName' => 'sinkName-fieldNotWritable', 'recordIndex' => 24, 'fields' => ['field-fieldNotWritable']],
                true,
            ],
            'UnwritableRecordException::notJsonEncodable' => [
                static fn(): DataFlowException => UnwritableRecordException::notJsonEncodable(sinkName: 'sinkName-notJsonEncodable', recordIndex: 24, previous: new \RuntimeException('cause of notJsonEncodable')),
                '[DF_5135] Sink "sinkName-notJsonEncodable" cannot write record #24: the record is not JSON-encodable.',
                ['sinkName' => 'sinkName-notJsonEncodable', 'recordIndex' => 24],
                true,
            ],
            'UnwritableRecordException::notXmlWritable' => [
                static fn(): DataFlowException => UnwritableRecordException::notXmlWritable(sinkName: 'sinkName-notXmlWritable', recordIndex: 24, previous: new \RuntimeException('cause of notXmlWritable')),
                '[DF_5135] Sink "sinkName-notXmlWritable" cannot write record #24: the record cannot be written as XML.',
                ['sinkName' => 'sinkName-notXmlWritable', 'recordIndex' => 24],
                true,
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('namedConstructors')]
    #[Test]
    public function aNamedConstructorWritesItsRuleAndKeepsItsData(\Closure $build, string $message, array $data, bool $keepsACause): void
    {
        $failure = $build();

        self::assertSame($message, $failure->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, $failure->{$property}, $property);
        }

        self::assertSame($keepsACause, $failure->getPrevious() instanceof \RuntimeException);
    }

    #[Test]
    public function everyNamedConstructorHasACase(): void
    {
        $named = [];

        foreach (glob(__DIR__ . '/../../../src/Exception/*Exception.php') ?: [] as $file) {
            $class = new \ReflectionClass('KaririCode\\DataFlow\\Exception\\' . basename($file, '.php'));

            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_STATIC) as $method) {
                if ($method->getDeclaringClass()->getName() === $class->getName()) {
                    $named[] = $class->getShortName() . '::' . $method->getName();
                }
            }
        }

        sort($named);
        $cases = array_keys(self::namedConstructors());
        sort($cases);

        self::assertSame($named, $cases);
    }
}
