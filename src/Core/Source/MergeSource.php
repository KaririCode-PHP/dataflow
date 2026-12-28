<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;

/**
 * Concatenates several sources (UNION ALL) into one record stream.
 *
 * Sources are consumed sequentially in declaration order; each is opened
 * lazily and closed as soon as it is exhausted, so only one file handle or
 * connection is active at a time. Records are re-indexed 0..n-1 across the
 * whole stream (stable across runs) and tagged "source:<name>" for
 * lineage; dead-letter state from inner sources is preserved.
 *
 * Preconditions: none; records are renumbered 0..n across the merged
 * sources, in source order.
 *
 * Thread-safety: reads its child sources one after another; one run at a time,
 * and the children keep their own state.
 *
 * Side effects: opens, reads and closes the merged sources in order.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Source\MergeSource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $source = MergeSource::of(
 *     new ArraySource([['id' => 1]], 'january'),
 *     new ArraySource([['id' => 2]], 'february'),
 * );
 * $sink = new ArraySink();
 * DataFlow::pipeline()->from($source)->into($sink)->run();
 *
 * assert($source->count() === 2);
 * assert($sink->records()[1]->tags() === ['source:february']);
 * ```
 *
 * References: SPEC-001 §11 (sources).
 *
 * @since 4.1.0
 *
 * @api
 */
final class MergeSource implements Source
{
    /** @param list<Source> $sources */
    private function __construct(
        private readonly array $sources,
    ) {}

    public static function of(Source ...$sources): self
    {
        return new self(array_values($sources));
    }

    #[\Override]
    public function open(): void {}

    #[\Override]
    public function cursor(): DataCursor
    {
        return new DataCursor($this->generate());
    }

    #[\Override]
    public function count(): ?int
    {
        $total = 0;

        foreach ($this->sources as $source) {
            $count = $source->count();
            if ($count === null) {
                return null;
            }
            $total += $count;
        }

        return $total;
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return 'merge:' . implode('+', array_map(static fn(Source $s): string => $s->name(), $this->sources));
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generate(): \Generator
    {
        $index = 0;

        foreach ($this->sources as $source) {
            $tag = 'source:' . $source->name();
            $source->open();

            try {
                foreach ($source->cursor() as $record) {
                    $tags = in_array($tag, $record->tags(), strict: true)
                        ? $record->tags()
                        : [...$record->tags(), $tag];

                    yield new ImmutableRecord(
                        index: $index++,
                        payload: $record->payload(),
                        tags: $tags,
                        deadLetterReason: $record->deadLetterReason(),
                    );
                }
            } finally {
                $source->close();
            }
        }
    }
}
