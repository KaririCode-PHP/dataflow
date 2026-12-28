<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Exception\CursorExhaustedException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Exception\SourceConfigurationException;

/**
 * Lazy, generator-backed cursor over a data source.
 *
 * DataCursor wraps a PHP generator to provide O(1) memory iteration
 * over arbitrarily large datasets. Records are assigned sequential
 * indices starting from 0 as they are emitted by the generator.
 *
 * MEMORY MODEL
 * ------------
 * At any point in time only one DataRecord occupies memory.
 * The underlying generator yields raw payloads; DataCursor wraps
 * each in an ImmutableRecord before surfacing it.
 *
 * REWIND SEMANTICS
 * ----------------
 * Generators are single-pass. To rewind, callers must re-open the
 * source and obtain a new cursor via Source::cursor(). This is the
 * responsibility of pipeline runners, not of DataCursor itself.
 *
 * Preconditions: current() requires valid() (DF_5124).
 *
 * Thread-safety: single pass over one generator; not rewindable; owned by one
 * run.
 *
 * Side effects: advancing the cursor advances the underlying generator, and
 * so reads the source.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\DataCursor;
 *
 * $cursor = new DataCursor((static function (): Generator {
 *     yield ['sku' => 'A-1'];   // a raw value is wrapped in an ImmutableRecord
 *     yield ['sku' => 'B-2'];
 * })());
 *
 * $skus = [];
 * foreach ($cursor as $position => $record) {
 *     $skus[$position] = $record->payload()['sku'];
 * }
 *
 * assert($skus === ['A-1', 'B-2']);
 * ```
 *
 * References: SPEC-001 §3 (contracts); ADR-002.
 *
 * @since 4.0.0
 *
 * @implements \Iterator<int, DataRecord>
 *
 * @api
 */
final class DataCursor implements \Iterator
{
    private int $index = 0;
    private ?DataRecord $current = null;
    private bool $valid = false;

    public function __construct(
        private readonly \Generator $generator,
    ) {
        $this->advance();
    }

    // ── Iterator ─────────────────────────────────────────────────────────

    #[\Override]
    public function current(): DataRecord
    {
        return $this->current ?? throw CursorExhaustedException::currentCalled();
    }

    #[\Override]
    public function key(): int
    {
        return $this->index - 1;
    }

    #[\Override]
    public function next(): void
    {
        $this->generator->next();
        $this->advance();
    }

    #[\Override]
    public function rewind(): void
    {
        // Generators cannot be rewound; callers must obtain a fresh cursor
    }

    #[\Override]
    public function valid(): bool
    {
        return $this->valid;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function advance(): void
    {
        $this->valid = $this->generator->valid();
        if (!$this->valid) {
            $this->current = null;
            return;
        }

        $raw = $this->generator->current();
        $this->current = $raw instanceof DataRecord
            ? $raw
            : new ImmutableRecord($this->index, $raw);
        ++$this->index;
    }
}
