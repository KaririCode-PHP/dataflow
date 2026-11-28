<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Exception;

use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\StageException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Exception\DataFlowException::class)]
#[CoversClass(\KaririCode\DataFlow\Exception\PipelineException::class)]
#[CoversClass(\KaririCode\DataFlow\Exception\SourceException::class)]
#[CoversClass(\KaririCode\DataFlow\Exception\SinkException::class)]
#[CoversClass(\KaririCode\DataFlow\Exception\StageException::class)]
final class ExceptionTest extends TestCase
{
    public function testPipelineExceptionMissingSource(): void
    {
        $e = PipelineException::missingSource('import-users');

        self::assertSame(5100, $e->getCode());
        self::assertStringStartsWith('[DF_5100]', $e->getMessage());
        self::assertStringContainsString('import-users', $e->getMessage());
        self::assertStringContainsString('no source', $e->getMessage());
    }

    public function testPipelineExceptionMissingSink(): void
    {
        $e = PipelineException::missingSink('export-orders');

        self::assertSame(5101, $e->getCode());
        self::assertStringStartsWith('[DF_5101]', $e->getMessage());
        self::assertStringContainsString('export-orders', $e->getMessage());
    }

    public function testPipelineExceptionInvalidBatchSize(): void
    {
        $e = PipelineException::invalidBatchSize(0);

        self::assertSame(5102, $e->getCode());
        self::assertStringStartsWith('[DF_5102]', $e->getMessage());
        self::assertStringContainsString('0', $e->getMessage());
    }

    public function testPipelineExceptionStageFailed(): void
    {
        $cause = new \RuntimeException('connection refused');
        $e     = PipelineException::stageFailed('enrich-stage', $cause);

        self::assertSame(5110, $e->getCode());
        self::assertStringStartsWith('[DF_5110]', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
        self::assertStringContainsString('enrich-stage', $e->getMessage());
    }

    public function testSourceExceptionFileNotFound(): void
    {
        $e = SourceException::fileNotFound('/data/missing.csv');

        self::assertSame(5122, $e->getCode());
        self::assertStringStartsWith('[DF_5122]', $e->getMessage());
        self::assertStringContainsString('/data/missing.csv', $e->getMessage());
    }

    public function testSourceExceptionOpenFailed(): void
    {
        $cause = new \RuntimeException('timeout');
        $e     = SourceException::openFailed('db-source', $cause);

        self::assertSame(5120, $e->getCode());
        self::assertStringStartsWith('[DF_5120]', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
    }

    public function testSinkExceptionWriteFailed(): void
    {
        $cause = new \RuntimeException('disk full');
        $e     = SinkException::writeFailed('csv-sink', $cause);

        self::assertSame(5130, $e->getCode());
        self::assertStringStartsWith('[DF_5130]', $e->getMessage());
        self::assertSame($cause, $e->getPrevious());
    }

    public function testSinkExceptionFlushFailed(): void
    {
        $cause = new \RuntimeException('network');
        $e     = SinkException::flushFailed('json-sink', $cause);

        self::assertSame(5131, $e->getCode());
        self::assertStringStartsWith('[DF_5131]', $e->getMessage());
    }

    public function testStageExceptionProcessingFailed(): void
    {
        $cause = new \RuntimeException('null pointer');
        $e     = StageException::processingFailed('map-stage', 42, $cause);

        self::assertSame(5111, $e->getCode());
        self::assertStringStartsWith('[DF_5111]', $e->getMessage());
        self::assertStringContainsString('map-stage', $e->getMessage());
        self::assertStringContainsString('42', $e->getMessage());
    }

    public function testStageExceptionInvalidConfiguration(): void
    {
        $e = StageException::invalidConfiguration('validate-stage', 'missing rule set');

        self::assertSame(5112, $e->getCode());
        self::assertStringStartsWith('[DF_5112]', $e->getMessage());
        self::assertStringContainsString('missing rule set', $e->getMessage());
    }

    public function testAllExceptionsExtendDataFlowException(): void
    {
        $exceptions = [
            PipelineException::missingSource('x'),
            SourceException::fileNotFound('/x'),
            SinkException::writeFailed('x', new \RuntimeException()),
            StageException::invalidConfiguration('x', 'x'),
        ];

        foreach ($exceptions as $e) {
            self::assertInstanceOf(DataFlowException::class, $e);
            self::assertInstanceOf(\RuntimeException::class, $e);
        }
    }
}
