<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Enum;

/**
 * Determines how a file-based sink behaves when the target file already exists.
 *
 * It applies to a run that starts from the beginning. A run that resumes from
 * a checkpoint appends to the CSV or JSON Lines file of the earlier run in
 * every mode, and a partial file of a run that crashed is not an "existing"
 * file for the next one with the same checkpoint.
 *
 * Preconditions: none.
 *
 * Thread-safety: pure enum; immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\JsonSink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 * use KaririCode\DataFlow\Enum\SaveMode;
 *
 * $file = sys_get_temp_dir() . '/save-mode.jsonl';
 * file_put_contents($file, "1\n");
 *
 * $orders = new ArraySource([2]);
 * DataFlow::pipeline()->from($orders)->into(new JsonSink($file, saveMode: SaveMode::Append))->run();
 * $lines = file_get_contents($file);
 * unlink($file);
 *
 * assert($lines === "1\n2\n");
 * ```
 *
 * References: SPEC-001 §12 (sinks); ADR-023.
 *
 * @since 4.1.0
 *
 * @api
 */
enum SaveMode
{
    /** Append new records after any existing content (not supported by XmlSink). */
    case Append;

    /** Truncate the file before writing; existing content is lost. Default of every file sink. */
    case Overwrite;

    /** Do nothing if the file already exists; all writes are silently dropped. */
    case IgnoreIfExists;

    /** Throw SinkException if the file already exists. */
    case ErrorIfExists;
}
