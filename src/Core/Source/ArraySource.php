<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;

/**
 * In-memory source over a PHP array.
 *
 * Records are indexed 0..n-1 in iteration order regardless of the array
 * keys, so associative and sparse arrays are safe. Intended for tests,
 * fixtures and small reference datasets (the array is held in memory).
 *
 * Preconditions: none; items become payloads as given, arrays or scalars.
 *
 * Thread-safety: immutable data; every cursor starts from the first element.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $source = new ArraySource([['id' => 1], ['id' => 2]], 'seed-orders');
 * $sink = new ArraySink();
 *
 * DataFlow::pipeline()->from($source)->into($sink)->run();
 *
 * assert($source->count() === 2 && $source->name() === 'seed-orders');
 * assert($sink->payloads() === [['id' => 1], ['id' => 2]]);
 * ```
 *
 * References: SPEC-001 §11 (sources).
 *
 * @since 4.0.0
 *
 * @api
 */
final class ArraySource implements Source
{
    /** @param array<array-key, mixed> $data */
    public function __construct(
        private readonly array $data,
        private readonly string $sourceName = 'array',
    ) {}

    #[\Override]
    public function open(): void {}

    #[\Override]
    public function cursor(): DataCursor
    {
        $data = $this->data;

        return new DataCursor((static function () use ($data): \Generator {
            $index = 0;
            foreach ($data as $item) {
                yield new ImmutableRecord($index++, $item);
            }
        })());
    }

    #[\Override]
    public function count(): int
    {
        return count($this->data);
    }

    #[\Override]
    public function close(): void {}

    #[\Override]
    public function name(): string
    {
        return $this->sourceName;
    }
}
