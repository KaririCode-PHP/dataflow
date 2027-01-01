<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * A sink that a resumed run can continue instead of starting its output again.
 *
 * A checkpoint tells the executor which records to skip, so what the
 * earlier run wrote for them must still be there. The sink describes its
 * output in position(), which the executor saves with the checkpoint. In the
 * next run canResume() compares it with what is there now: the executor then
 * calls resume(), or restart() and reads the source from the beginning.
 *
 * Preconditions: resume() and restart() replace open() for one run; write(),
 * flush() and close() follow as after open(). A position is a value that JSON
 * can hold; an empty one says nothing about the output, as in a checkpoint of
 * a release before 8.2. ['ignored' => true] is the mark of BranchSink for a
 * sink whose position() was null: it can resume when it would ignore its
 * records again.
 *
 * Thread-safety: as for Sink: one run at a time.
 *
 * Side effects: resume() opens the destination and keeps its content;
 * restart() does what open() does, and may replace what the earlier run left.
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
 *
 * $sink = new JsonSink($file);
 * $sink->open();
 * $sink->write(new ImmutableRecord(0, 1));
 * $sink->flush();
 * $position = $sink->position();
 * $sink->close();
 *
 * assert($sink->canResume($position));
 * $sink->resume($position);   // open() would empty the file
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
    /**
     * What identifies the output flushed so far, or null while the sink ignores its records.
     *
     * @return array<array-key, mixed>|null
     */
    public function position(): ?array;

    /**
     * Whether this sink can continue the output that $position describes.
     *
     * @param array<array-key, mixed> $position
     */
    public function canResume(array $position): bool;

    /**
     * Open the sink after what an earlier run wrote.
     *
     * @param array<array-key, mixed> $position
     *
     * @throws \KaririCode\DataFlow\Exception\SinkException
     */
    public function resume(array $position): void;

    /**
     * Open the sink for a run from the beginning, after a run that did not end.
     *
     * An output that is that run's own is not a file that "already exists" for a SaveMode.
     *
     * @param array<array-key, mixed> $position
     *
     * @throws \KaririCode\DataFlow\Exception\SinkException
     */
    public function restart(array $position): void;
}
