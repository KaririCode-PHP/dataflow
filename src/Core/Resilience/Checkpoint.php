<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Resilience;

use KaririCode\DataFlow\Exception\CheckpointFailedException;
use KaririCode\DataFlow\Exception\PipelineException;

/**
 * Durable progress marker enabling at-least-once resumption of a pipeline.
 *
 * INTEGRATION
 * -----------
 * Attached via PipelineBuilder::withCheckpoint(). BatchPipeline then:
 *  1. skips source records whose index <= resumeFrom();
 *  2. saves the last source index after each flushed batch;
 *  3. calls reset() when the run completes successfully.
 * A resumed run appends to the file of a CsvSink or JsonSink, whatever its
 * SaveMode, and so keeps what the earlier run wrote. When the sink writes to
 * another file, when the file has lost rows, or with an XmlSink, the run
 * starts from the beginning. Nothing is saved while a sink ignores its
 * records (SaveMode::IgnoreIfExists on an existing file).
 * Records between the last save and a crash are re-emitted on the next
 * run (at-least-once). Sources MUST yield stable indices across runs.
 *
 * DURABILITY
 * ----------
 * save() writes to a temporary file and rename()s it over the target, an
 * atomic replace on POSIX filesystems, so a crash mid-write never leaves a
 * truncated checkpoint.
 *
 * Preconditions: the storage directory exists and is writable (DF_5105
 * otherwise); the pipeline has no BufferingStage (DF_5104);
 * the open() of a sink of your own keeps what is there when a run resumes.
 *
 * Thread-safety: file-backed: one writer per pipeline name and directory;
 * concurrent runs with the same name overwrite each other.
 *
 * Side effects: save() writes a temporary file and renames it over the
 * checkpoint file; reset() deletes it.
 *
 * Spec V4.3 §8.1: infrastructure faults are recovered at the edge (resume after a crash).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Resilience\Checkpoint;
 *
 * $directory = sys_get_temp_dir();
 * $checkpoint = new Checkpoint('daily import', $directory);
 * $checkpoint->save(499);
 *
 * // the next process, after a crash, reads it back
 * assert((new Checkpoint('daily import', $directory))->resumeFrom() === 499);
 *
 * $checkpoint->reset();
 * assert(!is_file($checkpoint->path()));
 * ```
 *
 * References: POSIX rename() (atomic replacement); ADR-011, ADR-023.
 *
 * @see https://pubs.opengroup.org/onlinepubs/9799919799/functions/rename.html
 * @since 4.0.0
 *
 * @api
 */
final class Checkpoint
{
    private int $lastIndex = -1;

    /** @var array<array-key, mixed> */
    private array $position = [];

    private readonly string $filePath;

    public function __construct(
        private readonly string $pipelineName,
        private readonly string $storageDir = '/tmp',
    ) {
        $this->filePath = rtrim($storageDir, '/') . '/'
            . (preg_replace('/[^a-z0-9_-]/i', '_', $pipelineName) ?? 'pipeline') . '.checkpoint.json';
        $this->load();
    }

    /** @throws PipelineException DF_5105 when the checkpoint cannot be persisted */
    public function save(int $index): void
    {
        $this->saveWithPosition($index, []);
    }

    /**
     * save() with what the sink says about its output (ADR-023); index -1 marks a run that
     * opened its output and has saved nothing yet.
     *
     * @param array<array-key, mixed> $position
     *
     * @throws PipelineException DF_5105 when the checkpoint cannot be persisted
     *
     * @internal
     */
    public function saveWithPosition(int $index, array $position): void
    {
        $json = json_encode(
            ['index' => $index, 'pipeline' => $this->pipelineName, 'ts' => time(), 'sink' => $position],
            \JSON_THROW_ON_ERROR,
        );

        $tmp = $this->filePath . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($tmp, $json, \LOCK_EX) === false || !@rename($tmp, $this->filePath)) {
            @unlink($tmp);
            throw CheckpointFailedException::notPersisted($this->filePath);
        }

        $this->lastIndex = $index;
        $this->position  = $position;
    }

    /**
     * What the sink said about its output at the last save.
     *
     * @return array<array-key, mixed>
     *
     * @internal
     */
    public function position(): array
    {
        return $this->position;
    }

    /**
     * Index of the last durably processed source record, or -1 if none.
     */
    public function resumeFrom(): int
    {
        return $this->lastIndex;
    }

    public function hasCheckpoint(): bool
    {
        return $this->lastIndex >= 0;
    }

    public function path(): string
    {
        return $this->filePath;
    }

    public function reset(): void
    {
        $this->lastIndex = -1;
        $this->position  = [];

        if (file_exists($this->filePath)) {
            @unlink($this->filePath);
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** A checkpoint that is corrupt or that another pipeline saved counts as none. */
    private function load(): void
    {
        $data = $this->read();

        // Two names can share a file, because some characters become "_".
        if (($data['pipeline'] ?? $this->pipelineName) !== $this->pipelineName || !is_int($data['index'] ?? null)) {
            return;
        }

        $this->lastIndex = $data['index'];
        $this->position  = is_array($data['sink'] ?? null) ? $data['sink'] : [];
    }

    /** @return array<array-key, mixed> */
    private function read(): array
    {
        $raw = is_file($this->filePath) ? @file_get_contents($this->filePath) : false;

        if ($raw === false) {
            return [];
        }

        try {
            $data = json_decode($raw, associative: true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }
}
