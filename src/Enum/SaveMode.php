<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Enum;

/**
 * Determines how a file-based sink behaves when the target file already exists.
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
 *    new CsvSink('/out.csv', saveMode: SaveMode::Overwrite)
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
