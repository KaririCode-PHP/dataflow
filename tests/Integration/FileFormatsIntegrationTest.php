<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\NullSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\JsonSource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class FileFormatsIntegrationTest extends TestCase
{
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    // ── CSV → JSON pipeline ──────────────────────────────────────────────

    #[Test]
    public function csvSourceToJsonSinkFullPipeline(): void
    {
        $csvPath  = $this->tempFile('csv');
        $jsonPath = $this->tempFile('jsonl');

        file_put_contents($csvPath, "id,name,score\n1,Alice,0.95\n2,Bob,0.40\n3,Carol,0.88\n");

        $result = DataFlow::pipeline()
            ->named('csv-to-jsonl')
            ->from(new CsvSource($csvPath))
            ->pipe(new FilterStage(fn($p): bool => (float) $p['score'] >= 0.5, 'score-filter'))
            ->pipe(new MapStage(fn($p): array => [
                'id'    => (int) $p['id'],
                'name'  => $p['name'],
                'score' => (float) $p['score'],
            ], 'cast-types'))
            ->into(new JsonSink($jsonPath))
            ->run();

        self::assertSame(3, $result->processedCount);
        self::assertSame(2, $result->writtenCount); // Bob filtered out
        self::assertSame(1, $result->skippedCount);

        // Verify JSONL output
        $lines = array_filter(explode("\n", file_get_contents($jsonPath)));
        self::assertCount(2, $lines);

        $first = json_decode(array_values($lines)[0], true);
        self::assertSame(1, $first['id']);
        self::assertSame('Alice', $first['name']);
        self::assertSame(0.95, $first['score']);
    }

    #[Test]
    public function jsonSourceToArraySink(): void
    {
        $jsonPath = $this->tempFile('jsonl');
        file_put_contents(
            $jsonPath,
            '{"id":1,"active":true}' . "\n"
            . '{"id":2,"active":false}' . "\n"
            . '{"id":3,"active":true}' . "\n",
        );

        $sink   = new ArraySink();
        $result = DataFlow::pipeline()
            ->from(new JsonSource($jsonPath))
            ->pipe(new FilterStage(fn($p): bool => $p['active']))
            ->into($sink)
            ->run();

        self::assertSame(2, $result->writtenCount);
        self::assertSame([1, 3], array_column($sink->payloads(), 'id'));
    }

    #[Test]
    public function csvToCsvTransformation(): void
    {
        $inPath  = $this->tempFile('csv');
        $outPath = $this->tempFile('csv');

        file_put_contents($inPath, "email,country\nALICE@TEST.COM,BR\nBOB@TEST.COM,US\n");

        $result = DataFlow::pipeline()
            ->from(new CsvSource($inPath))
            ->pipe(new MapStage(fn($p): array => [...$p, 'email' => strtolower($p['email'])]))
            ->into(new CsvSink($outPath))
            ->run();

        self::assertSame(2, $result->writtenCount);

        $content = file_get_contents($outPath);
        self::assertStringContainsString('alice@test.com', $content);
        self::assertStringContainsString('bob@test.com', $content);
    }

    // ── Stop directive ───────────────────────────────────────────────────

    #[Test]
    public function stopDirectiveHaltsPipeline(): void
    {
        $stopAfter = 3;
        $count     = 0;

        $stopStage = new class ($stopAfter, $count) implements Stage {
            public function __construct(
                private readonly int $stopAfter,
                private int &$count,
            ) {}

            public function process(DataRecord $record): StageResult
            {
                ++$this->count;
                if ($this->count >= $this->stopAfter) {
                    return StageResult::stop($record);
                }
                return StageResult::continue($record);
            }

            public function name(): string
            {
                return 'stop-after-3';
            }
        };

        $data = array_map(fn(int $i): array => ['n' => $i], range(1, 100));

        $result = DataFlow::pipeline()
            ->from(new ArraySource($data))
            ->pipe($stopStage)
            ->into(new NullSink())
            ->run();

        self::assertTrue($result->wasStoppedEarly());
        self::assertLessThanOrEqual(10, $result->processedCount); // stopped well before 100
    }

    // ── Fail policy ──────────────────────────────────────────────────────

    #[Test]
    public function failPolicyHaltsPipelineOnException(): void
    {
        $this->expectException(\KaririCode\DataFlow\Exception\PipelineException::class);

        DataFlow::pipeline()
            ->from(new ArraySource([['ok' => true], ['bad' => true]]))
            ->pipe(new ValidateStage(fn($p): bool => isset($p['ok']), ErrorPolicy::Fail))
            ->into(new NullSink())
            ->onError(ErrorPolicy::Fail)
            ->run();
    }

    // ── MicroBatch mode ──────────────────────────────────────────────────

    #[Test]
    public function microBatchModeProcessesAllRecords(): void
    {
        $data = array_map(fn(int $i): array => ['n' => $i], range(1, 50));
        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->from(new ArraySource($data))
            ->into($sink)
            ->inMode(PipelineMode::MicroBatch)
            ->withBatchSize(10)
            ->run();

        self::assertSame(50, $result->writtenCount);
        self::assertSame(50, $result->processedCount);
    }

    // ── Performance sanity ───────────────────────────────────────────────

    #[Test]
    public function throughputIsPositive(): void
    {
        $data   = array_map(fn(int $i): array => ['n' => $i], range(1, 1000));
        $result = DataFlow::pipeline()
            ->from(new ArraySource($data))
            ->into(new NullSink())
            ->run();

        self::assertGreaterThan(0.0, $result->throughput());
        self::assertSame(1000, $result->writtenCount);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function tempFile(string $ext): string
    {
        $path = tempnam(sys_get_temp_dir(), "df_int_{$ext}_");
        $this->tempFiles[] = $path;
        return $path;
    }
}
