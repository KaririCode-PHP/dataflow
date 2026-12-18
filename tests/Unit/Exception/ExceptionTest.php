<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Exception;

use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\PipelineRuntimeException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SinkRuntimeException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\SourceNotFoundException;
use KaririCode\DataFlow\Exception\SourceRuntimeException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\StageRuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PipelineConfigurationException::class)]
#[CoversClass(PipelineRuntimeException::class)]
#[CoversClass(SourceNotFoundException::class)]
#[CoversClass(SourceRuntimeException::class)]
#[CoversClass(SinkRuntimeException::class)]
#[CoversClass(StageConfigurationException::class)]
#[CoversClass(StageRuntimeException::class)]
#[CoversClass(DfCode::class)]
final class ExceptionTest extends TestCase
{
    #[Test]
    public function pipelineExceptionMissingSource(): void
    {
        $e = PipelineConfigurationException::missingSource('import-users');

        self::assertSame(5100, $e->getCode());
        self::assertStringStartsWith('[DF_5100]', $e->getMessage());
        self::assertStringContainsString('import-users', $e->getMessage());
        self::assertStringContainsString('no source', $e->getMessage());
    }

    #[Test]
    public function pipelineExceptionMissingSink(): void
    {
        $e = PipelineConfigurationException::missingSink('export-orders');

        self::assertSame(5101, $e->getCode());
        self::assertStringStartsWith('[DF_5101]', $e->getMessage());
        self::assertStringContainsString('export-orders', $e->getMessage());
    }

    #[Test]
    public function pipelineExceptionInvalidBatchSize(): void
    {
        $e = PipelineConfigurationException::invalidBatchSize(0);

        self::assertSame(5102, $e->getCode());
        self::assertStringStartsWith('[DF_5102]', $e->getMessage());
        self::assertStringContainsString('0', $e->getMessage());
    }

    #[Test]
    public function pipelineExceptionStageFailed(): void
    {
        $cause = new \RuntimeException('connection refused');
        $e     = PipelineRuntimeException::stageFailed('enrich-stage', $cause);

        self::assertSame(5110, $e->getCode());
        self::assertStringStartsWith('[DF_5110]', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
        self::assertStringContainsString('enrich-stage', $e->getMessage());
    }

    #[Test]
    public function sourceExceptionFileNotFound(): void
    {
        $e = SourceNotFoundException::fileNotFound('/data/missing.csv');

        self::assertSame(5122, $e->getCode());
        self::assertStringStartsWith('[DF_5122]', $e->getMessage());
        self::assertStringContainsString('/data/missing.csv', $e->getMessage());
    }

    #[Test]
    public function sourceExceptionOpenFailed(): void
    {
        $cause = new \RuntimeException('timeout');
        $e     = SourceRuntimeException::openFailed('db-source', $cause);

        self::assertSame(5120, $e->getCode());
        self::assertStringStartsWith('[DF_5120]', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
    }

    #[Test]
    public function sinkExceptionWriteFailed(): void
    {
        $cause = new \RuntimeException('disk full');
        $e     = SinkRuntimeException::writeFailed('csv-sink', $cause);

        self::assertSame(5130, $e->getCode());
        self::assertStringStartsWith('[DF_5130]', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
    }

    #[Test]
    public function sinkExceptionFlushFailed(): void
    {
        $cause = new \RuntimeException('network');
        $e     = SinkRuntimeException::flushFailed('json-sink', $cause);

        self::assertSame(5131, $e->getCode());
        self::assertStringStartsWith('[DF_5131]', $e->getMessage());
    }

    #[Test]
    public function stageExceptionProcessingFailed(): void
    {
        $cause = new \RuntimeException('null pointer');
        $e     = StageRuntimeException::processingFailed('map-stage', 42, $cause);

        self::assertSame(5111, $e->getCode());
        self::assertStringStartsWith('[DF_5111]', $e->getMessage());
        self::assertStringContainsString('map-stage', $e->getMessage());
        self::assertStringContainsString('42', $e->getMessage());
    }

    #[Test]
    public function stageExceptionInvalidConfiguration(): void
    {
        $e = StageConfigurationException::invalidConfiguration('validate-stage', 'missing rule set');

        self::assertSame(5112, $e->getCode());
        self::assertStringStartsWith('[DF_5112]', $e->getMessage());
        self::assertStringContainsString('missing rule set', $e->getMessage());
    }

    #[Test]
    public function everyFailureIsADataFlowExceptionOnTheSplParentOfItsFamily(): void
    {
        $exceptions = [
            [PipelineConfigurationException::missingSource('x'), \InvalidArgumentException::class],
            [SourceNotFoundException::fileNotFound('/x'), \OutOfBoundsException::class],
            [SinkRuntimeException::writeFailed('x', new \RuntimeException()), \RuntimeException::class],
            [StageConfigurationException::invalidConfiguration('x', 'x'), \InvalidArgumentException::class],
        ];

        foreach ($exceptions as [$e, $splParent]) {
            self::assertInstanceOf(DataFlowException::class, $e);
            self::assertInstanceOf($splParent, $e);
            self::assertInstanceOf(DfCode::class, $e->errorCode);
        }
    }
}
