<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Capability contract for stages that emit only after the source is exhausted.
 *
 * During the streaming phase BatchPipeline hands every record reaching a
 * BufferingStage to process() and emits nothing downstream. After the
 * source cursor is exhausted — or after an upstream Stop directive — the
 * executor calls finalize() and runs each returned record through the
 * remaining stages. A Stop only ends source consumption; buffered work is
 * always finalized (ADR-009).
 *
 * Memory is implementation-specific: SortStage holds every record (O(N));
 * GroupByStage holds one accumulator set per group (O(groups)).
 *
 * Preconditions: finalize() is called once, after the source is exhausted, and
 * emits the buffered output.
 *
 * Thread-safety: implementations hold buffered records for one run; reset()
 * clears them before the next.
 *
 * Side effects: process() keeps records in the stage; finalize() emits them
 * and empties the buffer.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\SortStage;
 *
 * $stage = SortStage::byDesc('cents');   // a BufferingStage
 * foreach ([100, 900, 500] as $index => $cents) {
 *     $stage->process(new ImmutableRecord($index, ['cents' => $cents]));
 * }
 * assert($stage->bufferSize() === 3);
 *
 * $sorted = $stage->finalize();   // the executor calls it after the last source record
 *
 * assert($sorted[0]->payload() === ['cents' => 900] && $stage->bufferSize() === 0);
 * ```
 *
 * References: SPEC-001 §9 (stages); ADR-009.
 *
 * @since 4.1.1
 *
 * @api
 */
interface BufferingStage extends StatefulStage
{
    /**
     * Produce the output records and clear internal state.
     *
     * @return list<DataRecord>
     */
    public function finalize(): array;

    /** Units currently held: records for SortStage, groups for GroupByStage. */
    public function bufferSize(): int;
}
