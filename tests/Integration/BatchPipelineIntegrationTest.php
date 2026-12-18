<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration;

use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\EnrichStage;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class BatchPipelineIntegrationTest extends TestCase
{
    #[Test]
    public function fullPipelineFilterMapEnrich(): void
    {
        $users = [
            ['id' => 1, 'email' => 'ALICE@EXAMPLE.COM', 'active' => true,  'country' => 'BR'],
            ['id' => 2, 'email' => 'bob@example.com',   'active' => false, 'country' => 'US'],
            ['id' => 3, 'email' => 'CAROL@EXAMPLE.COM', 'active' => true,  'country' => 'DE'],
        ];

        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->named('user-import')
            ->from(new ArraySource($users))
            ->pipe(new FilterStage(fn($p): bool => $p['active']))
            ->pipe(new MapStage(fn($p): array => [...$p, 'email' => strtolower($p['email'])]))
            ->pipe(new EnrichStage(fn($p): array => ['email_domain' => explode('@', $p['email'])[1]]))
            ->into($sink)
            ->run();

        self::assertSame(3, $result->processedCount);
        self::assertSame(2, $result->writtenCount);
        self::assertSame(1, $result->skippedCount);
        self::assertSame(0, $result->deadLetterCount);
        self::assertFalse($result->wasStoppedEarly());

        $payloads = $sink->payloads();
        self::assertCount(2, $payloads);
        self::assertSame('alice@example.com', $payloads[0]['email']);
        self::assertSame('example.com', $payloads[0]['email_domain']);
        self::assertSame('carol@example.com', $payloads[1]['email']);
    }

    #[Test]
    public function validationDeadLettersInvalidRecords(): void
    {
        $data = [
            ['id' => 1, 'name' => 'Alice'],   // valid
            ['name' => 'Bob'],                  // missing id → dead-letter
            ['id' => 3, 'name' => 'Carol'],   // valid
        ];

        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->named('validation-test')
            ->from(new ArraySource($data))
            ->pipe(new ValidateStage(fn($p): bool => isset($p['id']), ErrorPolicy::DeadLetter))
            ->into($sink)
            ->run();

        self::assertSame(3, $result->processedCount);
        self::assertSame(2, $result->writtenCount);
        self::assertSame(1, $result->deadLetterCount);
        self::assertSame(0, $result->skippedCount);

        self::assertCount(1, $result->deadLetterRecords);
        self::assertSame(['name' => 'Bob'], $result->deadLetterRecords[0]->payload());
    }

    #[Test]
    public function deduplicationWithinRun(): void
    {
        $data = [
            ['id' => 'a', 'val' => 1],
            ['id' => 'b', 'val' => 2],
            ['id' => 'a', 'val' => 3], // duplicate
            ['id' => 'c', 'val' => 4],
            ['id' => 'b', 'val' => 5], // duplicate
        ];

        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->from(new ArraySource($data))
            ->pipe(new DeduplicateStage(fn($p): string => $p['id']))
            ->into($sink)
            ->run();

        self::assertSame(3, $result->writtenCount);
        self::assertSame(2, $result->skippedCount);
    }

    #[Test]
    public function streamModeFlushesPerRecord(): void
    {
        $data = array_map(fn(int $i): array => ['n' => $i], range(1, 10));
        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->from(new ArraySource($data))
            ->into($sink)
            ->inMode(PipelineMode::Stream)
            ->run();

        self::assertSame(10, $result->writtenCount);
    }

    #[Test]
    public function emptySourceProducesZeroResult(): void
    {
        $sink   = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new ArraySource([]))
            ->into($sink)
            ->run();

        self::assertSame(0, $result->processedCount);
        self::assertSame(0, $result->writtenCount);
        self::assertSame(1.0, $result->successRate());
    }

    #[Test]
    public function pipelineResultSummaryFormat(): void
    {
        $sink   = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new ArraySource([['x' => 1]]))
            ->into($sink)
            ->run();

        self::assertStringContainsString('processed=1', $result->summary());
        self::assertStringContainsString('written=1', $result->summary());
        self::assertStringContainsString('throughput=', $result->summary());
    }
}
