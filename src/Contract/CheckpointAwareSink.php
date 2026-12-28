<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * A sink that a resumed run can continue instead of starting its output again.
 *
 * A checkpoint tells the executor which records to skip, so what the
 * earlier run wrote for them must stay. The executor calls resume() instead
 * of open() when it skips records, and saves no checkpoint while
 * canResume() answers false. PipelineDefinition refuses a checkpoint with a
 * sink that answers false before it is open.
 *
 * Preconditions: resume() replaces open() for one run; write(), flush() and
 * close() follow as after open().
 *
 * Thread-safety: as for Sink: one run at a time.
 *
 * Side effects: resume() opens the destination and keeps its content.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Sink\JsonSink;
 *
 * $file = sys_get_temp_dir() . '/checkpoint-aware.jsonl';
 * file_put_contents($file, "1\n");
 *
 * $sink = new JsonSink($file);   // open() would empty the file
 * assert($sink->canResume());
 * $sink->resume();
 * $sink->write(new ImmutableRecord(1, 2));
 * $sink->close();
 * $lines = file_get_contents($file);
 * unlink($file);
 *
 * assert($lines === "1\n2\n");
 * ```
 *
 * References: ADR-023 (what a resumed run does to its sink).
 *
 * @since 8.2.0
 *
 * @internal
 */
interface CheckpointAwareSink extends Sink
{
    /** Whether a later run can continue what this sink is writing. */
    public function canResume(): bool;

    /**
     * Open the sink after what an earlier run wrote.
     *
     * @throws \KaririCode\DataFlow\Exception\SinkException
     */
    public function resume(): void;
}
