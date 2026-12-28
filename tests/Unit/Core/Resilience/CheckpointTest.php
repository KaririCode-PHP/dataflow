<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Resilience;

use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use KaririCode\DataFlow\Exception\CheckpointFailedException;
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

    public static function corruptCheckpoints(): iterable
    {
        yield 'malformed JSON' => ['{'];
        yield 'scalar JSON' => ['42'];
        yield 'missing index' => ['{"pipeline":"job"}'];
        yield 'other pipeline' => ['{"index":3,"pipeline":"another job"}'];
        yield 'string index' => ['{"index":"42"}'];
    }

    #[DataProvider('corruptCheckpoints')]
    #[Test]
    public function corruptCheckpointRestartsFromBeginning(string $content): void
    {
        $checkpoint = new Checkpoint('job', $this->storageDir);
        file_put_contents($checkpoint->path(), $content);
        $reloaded = new Checkpoint('job', $this->storageDir);
        self::assertFalse($reloaded->hasCheckpoint());
        self::assertSame(-1, $reloaded->resumeFrom());
    }

    #[Test]
    public function aNameThatSharesTheFileOfAnotherPipelineDoesNotTakeItsPosition(): void
    {
        $first = new Checkpoint('orders/eu', $this->storageDir);
        $first->save(3);

        $second = new Checkpoint('orders_eu', $this->storageDir);
        self::assertSame($first->path(), $second->path());
        self::assertSame(-1, $second->resumeFrom());
        self::assertSame(3, (new Checkpoint('orders/eu', $this->storageDir))->resumeFrom());
    }

    #[Test]
    public function thePositionOfTheSinkIsKeptWithTheIndexAndClearedWithIt(): void
    {
        $checkpoint = new Checkpoint('job', $this->storageDir);
        self::assertSame([], $checkpoint->position());

        $checkpoint->saveWithPosition(4, ['length' => 12]);
        self::assertSame(['length' => 12], $checkpoint->position());
        $reloaded = new Checkpoint('job', $this->storageDir);
        self::assertSame(4, $reloaded->resumeFrom());
        self::assertSame(['length' => 12], $reloaded->position());

        $checkpoint->save(5);
        self::assertSame([], (new Checkpoint('job', $this->storageDir))->position());

        $reloaded->reset();
        self::assertSame([], $reloaded->position());
    }

    #[Group('fail-closed')]
    #[Test]
    public function failedPersistenceDoesNotAdvanceInMemoryState(): void
    {
        $checkpoint = new Checkpoint('job', $this->storageDir . '/missing');
        try {
            $checkpoint->save(42);
            self::fail('Persistence in a missing directory must fail.');
        } catch (CheckpointFailedException) {
            self::assertFalse($checkpoint->hasCheckpoint());
            self::assertSame(-1, $checkpoint->resumeFrom());
        }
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
