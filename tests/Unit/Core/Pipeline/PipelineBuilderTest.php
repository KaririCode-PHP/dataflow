<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Pipeline;

use KaririCode\DataFlow\Contract\Sink;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Pipeline\PipelineBuilder::class)]
final class PipelineBuilderTest extends TestCase
{
    private Source $source;
    private Sink $sink;

    protected function setUp(): void
    {
        $this->source = $this->createStub(Source::class);
        $this->source->method('cursor')->willReturn(new DataCursor((fn(): \Generator => yield from [])()));
        $this->source->method('count')->willReturn(0);
        $this->source->method('name')->willReturn('stub');

        $this->sink = $this->createStub(Sink::class);
        $this->sink->method('name')->willReturn('stub');
        $this->sink->method('writtenCount')->willReturn(0);
    }

    #[Test]
    public function buildProducesDefinitionWithDefaults(): void
    {
        $def = PipelineBuilder::create()
            ->from($this->source)
            ->into($this->sink)
            ->build();

        self::assertSame($this->source, $def->source);
        self::assertSame($this->sink, $def->sink);
        self::assertSame([], $def->stages);
        self::assertSame(PipelineMode::Batch, $def->settings->execution->mode);
        self::assertSame(ErrorPolicy::DeadLetter, $def->settings->execution->errorPolicy);
        self::assertSame(500, $def->settings->execution->batchSize);
        self::assertSame('unnamed', $def->name());
    }

    #[Test]
    public function builderIsImmutable(): void
    {
        $base = PipelineBuilder::create();
        $withSource = $base->from($this->source);

        // Base builder unaffected
        self::assertNotSame($base, $withSource);
    }

    #[Test]
    public function namedSetsName(): void
    {
        $def = PipelineBuilder::create()
            ->named('import-users')
            ->from($this->source)
            ->into($this->sink)
            ->build();

        self::assertSame('import-users', $def->name());
    }

    #[Test]
    public function pipeAddsStages(): void
    {
        $stage1 = new FilterStage(fn($p): bool => true);
        $stage2 = new FilterStage(fn($p): bool => true);

        $def = PipelineBuilder::create()
            ->from($this->source)
            ->pipe($stage1)
            ->pipe($stage2)
            ->into($this->sink)
            ->build();

        self::assertCount(2, $def->stages);
        self::assertSame($stage1, $def->stages[0]);
        self::assertSame($stage2, $def->stages[1]);
    }

    #[Test]
    public function missingSourceThrows(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage("has no source configured");

        PipelineBuilder::create()->into($this->sink)->build();
    }

    #[Test]
    public function missingSinkThrows(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage("has no sink configured");

        PipelineBuilder::create()->from($this->source)->build();
    }

    #[Test]
    public function invalidBatchSizeThrows(): void
    {
        $this->expectException(PipelineException::class);

        PipelineBuilder::create()->withBatchSize(0);
    }

    #[Test]
    public function customOptions(): void
    {
        $def = PipelineBuilder::create()
            ->from($this->source)
            ->into($this->sink)
            ->inMode(PipelineMode::Stream)
            ->onError(ErrorPolicy::Fail)
            ->withBatchSize(100)
            ->build();

        self::assertSame(PipelineMode::Stream, $def->settings->execution->mode);
        self::assertSame(ErrorPolicy::Fail, $def->settings->execution->errorPolicy);
        self::assertSame(100, $def->settings->execution->batchSize);
    }
}
