<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Sink;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Sink;

/**
 * Discard sink — drops all records silently.
 *
 * Used in profiling runs, dry-run pipelines, and unit tests
 * where the sink side-effect is irrelevant.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless; discards every record.
 *
 * Side effects: none; records are discarded.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 *    new NullSink() // discard all records (dry-run mode)
 *
 * @since 4.0.0
 *
 * @api
 */
final class NullSink implements Sink
{
    private int $written = 0;

    #[\Override]
    public function open(): void {}

    #[\Override]
    public function write(DataRecord $record): void
    {
        ++$this->written;
    }

    #[\Override]
    public function flush(): void {}

    #[\Override]
    public function writtenCount(): int
    {
        return $this->written;
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return 'null';
    }
}
