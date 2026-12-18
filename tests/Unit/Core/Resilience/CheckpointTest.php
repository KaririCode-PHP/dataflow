<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Resilience;

use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(\KaririCode\DataFlow\Core\Resilience\Checkpoint::class)]
final class CheckpointTest extends TestCase
{
    private string $storageDir;

    protected function setUp(): void
    {
        $this->storageDir = sys_get_temp_dir() . '/checkpoint_tests_' . uniqid();
        mkdir($this->storageDir, 0777, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->storageDir . '/*') ?: []);
        rmdir($this->storageDir);
    }

    #[Test]
    public function newCheckpointHasNoResumption(): void
    {
        $cp = new Checkpoint('test-pipeline', $this->storageDir);

        self::assertFalse($cp->hasCheckpoint());
        self::assertSame(-1, $cp->resumeFrom());
    }

    #[Test]
    public function savePersistsIndex(): void
    {
        $cp = new Checkpoint('import-users', $this->storageDir);
        $cp->save(999);

        self::assertTrue($cp->hasCheckpoint());
        self::assertSame(999, $cp->resumeFrom());
    }

    #[Test]
    public function reloadRestoresPersistedIndex(): void
    {
        $cp1 = new Checkpoint('import-orders', $this->storageDir);
        $cp1->save(4999);

        // Simulate process restart — new Checkpoint instance reads the file
        $cp2 = new Checkpoint('import-orders', $this->storageDir);

        self::assertTrue($cp2->hasCheckpoint());
        self::assertSame(4999, $cp2->resumeFrom());
    }

    #[Test]
    public function resetClearsCheckpoint(): void
    {
        $cp = new Checkpoint('import-products', $this->storageDir);
        $cp->save(100);
        $cp->reset();

        self::assertFalse($cp->hasCheckpoint());
        self::assertSame(-1, $cp->resumeFrom());

        // File also deleted — new instance shows no checkpoint
        $cp2 = new Checkpoint('import-products', $this->storageDir);
        self::assertFalse($cp2->hasCheckpoint());
    }

    #[Test]
    public function multiplePipelinesHaveIndependentCheckpoints(): void
    {
        $cp1 = new Checkpoint('pipeline-a', $this->storageDir);
        $cp2 = new Checkpoint('pipeline-b', $this->storageDir);

        $cp1->save(100);
        $cp2->save(200);

        self::assertSame(100, $cp1->resumeFrom());
        self::assertSame(200, $cp2->resumeFrom());
    }

    #[Test]
    public function saveUpdatesInMemoryStateImmediately(): void
    {
        $cp = new Checkpoint('live-update', $this->storageDir);

        $cp->save(0);
        self::assertSame(0, $cp->resumeFrom());

        $cp->save(500);
        self::assertSame(500, $cp->resumeFrom());

        $cp->save(999);
        self::assertSame(999, $cp->resumeFrom());
    }
}
