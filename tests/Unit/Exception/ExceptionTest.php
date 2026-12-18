<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Exception;

use KaririCode\DataFlow\Core\FailureDetail;
use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\InvalidBatchSizeException;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\MissingSinkException;
use KaririCode\DataFlow\Exception\MissingSourceException;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\RecordRejectedException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SinkFlushFailedException;
use KaririCode\DataFlow\Exception\SinkIoFailedException;
use KaririCode\DataFlow\Exception\SinkWriteFailedException;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\SourceFileNotFoundException;
use KaririCode\DataFlow\Exception\SourceOpenFailedException;
use KaririCode\DataFlow\Exception\SourceProtocolException;
use KaririCode\DataFlow\Exception\SourceReadFailedException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Exception\UnsupportedValueException;
use KaririCode\DataFlow\Exception\UnwritableRecordException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MissingSourceException::class)]
#[CoversClass(MissingSinkException::class)]
#[CoversClass(InvalidBatchSizeException::class)]
#[CoversClass(PipelineConfigurationException::class)]
#[CoversClass(RecordRejectedException::class)]
#[CoversClass(StageFailedException::class)]
#[CoversClass(StageProcessingFailedException::class)]
#[CoversClass(StageConfigurationException::class)]
#[CoversClass(InvalidRecordException::class)]
#[CoversClass(SourceOpenFailedException::class)]
#[CoversClass(SourceReadFailedException::class)]
#[CoversClass(SourceFileNotFoundException::class)]
#[CoversClass(SourceConfigurationException::class)]
#[CoversClass(SourceProtocolException::class)]
#[CoversClass(SinkWriteFailedException::class)]
#[CoversClass(SinkFlushFailedException::class)]
#[CoversClass(SinkIoFailedException::class)]
#[CoversClass(UnsupportedValueException::class)]
#[CoversClass(UnwritableRecordException::class)]
#[CoversClass(FailureDetail::class)]
#[CoversClass(DfCode::class)]
final class ExceptionTest extends TestCase
{
    #[Test]
    public function pipelineExceptionMissingSource(): void
    {
        $e = MissingSourceException::forPipeline('import-users');

        self::assertSame(5100, $e->getCode());
        self::assertSame('[DF_5100] Pipeline "import-users" has no source configured.', $e->getMessage());
        self::assertSame('import-users', $e->pipeline);
    }

    #[Test]
    public function pipelineExceptionMissingSink(): void
    {
        $e = MissingSinkException::forPipeline('export-orders');

        self::assertSame(5101, $e->getCode());
        self::assertSame('[DF_5101] Pipeline "export-orders" has no sink configured.', $e->getMessage());
        self::assertSame('export-orders', $e->pipeline);
    }

    #[Test]
    public function aRefusedBatchSizeIsDataNotText(): void
    {
        $e = InvalidBatchSizeException::belowOne(-3);

        self::assertSame(5102, $e->getCode());
        self::assertSame('[DF_5102] The batch size must be at least 1.', $e->getMessage());
        self::assertSame(-3, $e->size);
    }

    #[Test]
    public function aHaltNamesTheStageAndKeepsItsCauseOutOfTheMessage(): void
    {
        $cause = new \RuntimeException('connection refused to 10.0.0.7');
        $e     = StageFailedException::halted('enrich-stage', $cause);

        self::assertSame(5110, $e->getCode());
        self::assertSame('[DF_5110] Stage "enrich-stage" failed.', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
        self::assertSame('enrich-stage', $e->stageName);
        self::assertInstanceOf(PipelineException::class, $e, 'a halt is a failure of the pipeline');
    }

    #[Test]
    public function sourceExceptionFileNotFound(): void
    {
        $e = SourceFileNotFoundException::atPath('/data/missing.csv');

        self::assertSame(5122, $e->getCode());
        self::assertSame('[DF_5122] The source file "/data/missing.csv" does not exist.', $e->getMessage());
        self::assertSame('/data/missing.csv', $e->path);
    }

    #[Test]
    public function sourceExceptionOpenFailed(): void
    {
        $cause = new \RuntimeException('timeout');
        $e     = SourceOpenFailedException::forSource('db-source', $cause);

        self::assertSame(5120, $e->getCode());
        self::assertSame('[DF_5120] Source "db-source" failed to open.', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
    }

    #[Test]
    public function aReadFailureCarriesWhereItStopped(): void
    {
        $row   = SourceReadFailedException::afterRow('orders', 41);
        $curl  = SourceReadFailedException::curlFailed('feed', 28);
        $wait  = SourceReadFailedException::rateLimitExceeded('feed', 5);
        $cause = new \JsonException('Syntax error');
        $read  = SourceReadFailedException::fromCause('feed', $cause);

        self::assertSame([5121, 41, 28, 5], [$row->getCode(), $row->position, $curl->curlError, $wait->waitedSeconds]);
        self::assertSame('[DF_5121] Source "orders" read error: reading failed after row 41.', $row->getMessage());
        self::assertSame($cause, $read->getPrevious());
        self::assertStringNotContainsString('Syntax error', $read->getMessage());
    }

    #[Test]
    public function aProtocolErrorCarriesTheStatusAndNotTheUrl(): void
    {
        $e = SourceProtocolException::statusNotOk('feed', 503);

        self::assertSame([5125, 503], [$e->getCode(), $e->status]);
        self::assertSame('[DF_5125] Source "feed" protocol error: the server answered HTTP 503.', $e->getMessage());
        self::assertSame(ErrorKind::Protocol, $e->kind);
    }

    #[Test]
    public function aSourceSettingIsNamedByItsRule(): void
    {
        $e = SourceConfigurationException::timeoutBelowOne();

        self::assertSame([5123, 'http', 1], [$e->getCode(), $e->subject, $e->minimum]);
        self::assertSame('[DF_5123] The HTTP options are invalid: timeoutSeconds must be at least 1.', $e->getMessage());
    }

    #[Test]
    public function sinkExceptionWriteFailed(): void
    {
        $cause = new \RuntimeException('disk full');
        $e     = SinkWriteFailedException::forSink('csv-sink', $cause);

        self::assertSame(5130, $e->getCode());
        self::assertSame('[DF_5130] Sink "csv-sink" write failed.', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
    }

    #[Test]
    public function sinkExceptionFlushFailed(): void
    {
        $e = SinkFlushFailedException::forSink('json-sink', new \RuntimeException('network'));

        self::assertSame(5131, $e->getCode());
        self::assertSame('[DF_5131] Sink "json-sink" flush failed.', $e->getMessage());
    }

    #[Test]
    public function aFileThatCannotBeWrittenHasItsOwnCode(): void
    {
        $e = SinkIoFailedException::shortWrite('out');

        self::assertSame(5136, $e->getCode(), 'since 8.0.0 an I/O failure is no longer coded as a failed flush');
        self::assertSame('[DF_5136] Sink "out" I/O failed: a short write (disk full or stream closed).', $e->getMessage());
        self::assertSame(ErrorKind::Runtime, $e->kind);
    }

    #[Test]
    public function aRecordASinkCannotWriteKeepsItsFieldsOutOfTheMessage(): void
    {
        $e = UnwritableRecordException::fieldsNotInHeader('csv', 9, ['ssn', 'card']);

        self::assertSame([5135, 9, ['ssn', 'card']], [$e->getCode(), $e->recordIndex, $e->fields]);
        self::assertStringNotContainsString('ssn', $e->getMessage());
        self::assertInstanceOf(SinkException::class, $e);
    }

    #[Test]
    public function anUnsupportedValueIsNamedByItsType(): void
    {
        $attribute = UnsupportedValueException::arrayInAttribute('@tags');
        $json      = UnsupportedValueException::notJsonEncodable(new \JsonException('Inf and NaN cannot be JSON encoded'));

        self::assertSame([5133, 'array', '@tags'], [$attribute->getCode(), $attribute->type, $attribute->attribute]);
        self::assertSame('[DF_5133] An array cannot be written as the XML attribute "@tags".', $attribute->getMessage());
        self::assertInstanceOf(\JsonException::class, $json->getPrevious());
    }

    #[Test]
    public function stageExceptionProcessingFailed(): void
    {
        $cause = new \RuntimeException('null pointer');
        $e     = StageProcessingFailedException::onRecord('map-stage', 42, $cause);

        self::assertSame(5111, $e->getCode());
        self::assertSame('[DF_5111] Stage "map-stage" failed on record #42.', $e->getMessage());
        self::assertSame([42, $cause], [$e->recordIndex, $e->getPrevious()]);
    }

    #[Test]
    public function aStageSettingIsNamedByItsRule(): void
    {
        $e = StageConfigurationException::limitBelowOne('first');

        self::assertSame([5112, 'first', 1], [$e->getCode(), $e->stageName, $e->minimum]);
        self::assertSame('[DF_5112] Stage "first" misconfigured: the limit must be at least 1.', $e->getMessage());
        self::assertSame('int', StageConfigurationException::validatorResultUnsupported('v', 3)->returnedType);
    }

    #[Test]
    public function anInvalidRecordCarriesTheViolationsAsData(): void
    {
        $e = InvalidRecordException::violations('validate', 4, ['email: "ana@" is not an e-mail']);

        self::assertSame([5113, 4, ['email: "ana@" is not an e-mail']], [$e->getCode(), $e->recordIndex, $e->violations]);
        self::assertSame('[DF_5113] Stage "validate" rejected record #4: the record breaks the rules of the validator.', $e->getMessage());
        self::assertSame(ErrorKind::Validation, $e->kind);
        self::assertInstanceOf(StageException::class, $e);
    }

    #[Test]
    public function aRejectedRecordNamesItsSourceOrTheSchemaFields(): void
    {
        $bySource = RecordRejectedException::bySource('csv:in.csv', 2, 'CSV row 3 has 1 fields');
        $bySchema = RecordRejectedException::bySchema(7, ['email', 'age']);

        self::assertSame(['csv:in.csv', 2, 'CSV row 3 has 1 fields'], [$bySource->origin, $bySource->recordIndex, $bySource->deadLetterReason]);
        self::assertSame('[DF_5106] Record #2 rejected by source "csv:in.csv".', $bySource->getMessage());
        self::assertSame(['schema', ['email', 'age']], [$bySchema->origin, $bySchema->fields]);
        self::assertSame('[DF_5106] Record #7 breaks the schema on "email", "age".', $bySchema->getMessage());
    }

    #[Test]
    public function aPipelineSettingIsNamedByItsRule(): void
    {
        $e = PipelineConfigurationException::invalidColumnDefault('age', 'integer');

        self::assertSame([5104, 'schema', 'age', 'integer'], [$e->getCode(), $e->subject, $e->column, $e->type]);
        self::assertSame('[DF_5104] The default of schema column "age" is not a valid integer.', $e->getMessage());
    }

    #[Test]
    public function aFailureDetailKeepsWhatTheMessageLeavesOut(): void
    {
        $invalid = InvalidRecordException::violations('validate', 1, ['email: required', 'age: must be an integer']);
        $failed  = StageProcessingFailedException::onRecord('map', 3, new \RuntimeException('bad row'));

        self::assertSame(
            '[DF_5113] Stage "validate" rejected record #1: the record breaks the rules of the validator. Violations: email: required; age: must be an integer',
            FailureDetail::of($invalid),
        );
        self::assertSame('[DF_5111] Stage "map" failed on record #3. Cause: bad row', FailureDetail::of($failed));
        self::assertSame('[DF_5112] Stage "s" misconfigured: the limit must be at least 1.', FailureDetail::of(StageConfigurationException::limitBelowOne('s')));
    }

    #[Test]
    public function everyFailureIsADataFlowExceptionOnTheSplParentOfItsFamily(): void
    {
        $exceptions = [
            [MissingSourceException::forPipeline('x'), \InvalidArgumentException::class, PipelineException::class],
            [SourceFileNotFoundException::atPath('/x'), \OutOfBoundsException::class, SourceException::class],
            [SinkWriteFailedException::forSink('x', new \RuntimeException()), \RuntimeException::class, SinkException::class],
            [StageConfigurationException::limitBelowOne('x'), \InvalidArgumentException::class, StageException::class],
            [InvalidRecordException::payloadNotAnArray('x', 0, 'text'), \DomainException::class, StageException::class],
        ];

        foreach ($exceptions as [$e, $splParent, $area]) {
            self::assertInstanceOf(DataFlowException::class, $e);
            self::assertInstanceOf($splParent, $e);
            self::assertInstanceOf($area, $e);
            self::assertInstanceOf(DfCode::class, $e->errorCode);
        }
    }
}
