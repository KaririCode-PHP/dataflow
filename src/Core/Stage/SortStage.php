<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\BufferingStage;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Buffers all records and emits them sorted when finalize() is called.
 *
 * WARNING: Loads the full dataset into memory. Use only on datasets that
 * fit within the available PHP memory limit. For large datasets, prefer
 * sorting at the source (SQL ORDER BY, pre-sorted files).
 *
 * BatchPipeline detects the BufferingStage contract and calls finalize()
 * after the source cursor is exhausted.
 *
 * ORDERING
 * --------
 * Stable (PHP 8 usort). Numbers and numeric strings compare numerically
 * (so CSV '10' sorts after '2'), other strings byte-wise; numbers precede
 * strings. Nulls and missing fields are last in both directions.
 *
 * Preconditions: the whole input is buffered until the source ends, so
 * memory grows with it; numbers rank before strings, then other values; a
 * missing field sorts as null.
 *
 * Thread-safety: holds per-run state that the executor clears with reset()
 * before each run; one run at a time per instance.
 *
 * Side effects: keeps every record in memory until finalize(); reset()
 * clears the buffer.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Stage\SortStage;
 * use KaririCode\DataFlow\DataFlow;
 *
 * $sink = new ArraySink();
 *
 * DataFlow::pipeline()
 *     ->from(new ArraySource([['total' => '100'], ['total' => '9'], ['total' => null]]))
 *     ->pipe(SortStage::by('total'))
 *     ->into($sink)
 *     ->run();
 *
 * // numeric strings sort as numbers and null goes last
 * assert(array_column($sink->payloads(), 'total') === ['9', '100', null]);
 * ```
 *
 * References: PHP RFC, Make sorting stable.
 *
 * @see https://wiki.php.net/rfc/stable_sorting
 * @since 4.1.0
 *
 * @api
 */
final class SortStage implements BufferingStage
{
    /** @var list<DataRecord> */
    private array $buffer = [];

    public function __construct(
        private readonly string $field,
        private readonly bool   $ascending  = true,
        private readonly string $stageName  = 'sort',
    ) {}

    public static function by(string $field, bool $ascending = true): self
    {
        return new self($field, $ascending);
    }

    public static function byDesc(string $field): self
    {
        return new self($field, ascending: false);
    }

    /**
     * Buffers the record for sorting. Returns Skip because sorted
     * records are only emitted via finalize() after source exhaustion.
     */
    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $this->buffer[] = $record;

        return StageResult::skip($record, 'buffered for sorting');
    }

    /**
     * Sort all buffered records and return them in order.
     * Clears the internal buffer after computation.
     *
     * @return list<DataRecord>
     */
    #[\Override]
    public function finalize(): array
    {
        $buffer = $this->buffer;
        $this->buffer = [];

        usort($buffer, function (DataRecord $a, DataRecord $b): int {
            $va = $this->valueOf($a);
            $vb = $this->valueOf($b);

            // Nulls (and missing fields) sort last in both directions.
            if ($va === null || $vb === null) {
                return ($va === null) <=> ($vb === null);
            }

            $cmp = self::compare($va, $vb);

            return $this->ascending ? $cmp : -$cmp;
        });

        return $buffer;
    }

    #[\Override]
    public function reset(): void
    {
        $this->buffer = [];
    }

    private function valueOf(DataRecord $record): mixed
    {
        $payload = $record->payload();

        return is_array($payload) ? ($payload[$this->field] ?? null) : null;
    }

    /**
     * Total order over non-null values, by class then value:
     * numbers and numeric strings (numeric comparison, as PHP 8 `<=>`)
     * < other strings (byte-wise) < anything else (PHP `<=>`).
     */
    private static function compare(mixed $a, mixed $b): int
    {
        $rankA = self::rank($a);
        $rankB = self::rank($b);

        if ($rankA !== $rankB) {
            return $rankA <=> $rankB;
        }

        if ($rankA === 1 && is_string($a) && is_string($b)) {
            return strcmp($a, $b) <=> 0;
        }

        // Rank 0: PHP 8 `<=>` compares ints, floats and numeric strings numerically.
        return $a <=> $b;
    }

    private static function rank(mixed $value): int
    {
        return match (true) {
            is_int($value), is_float($value), is_string($value) && is_numeric($value) => 0,
            is_string($value)                                                        => 1,
            default                                                                  => 2,
        };
    }

    #[\Override]
    public function bufferSize(): int
    {
        return count($this->buffer);
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
