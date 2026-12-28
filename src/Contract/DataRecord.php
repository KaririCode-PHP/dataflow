<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Contract;

/**
 * Immutable unit of data flowing through a pipeline.
 *
 * A DataRecord is the fundamental value object of KaririCode\DataFlow.
 * It carries a typed payload, positional metadata, and a tag set
 * from source ingestion to final sink emission without mutation.
 *
 * IMMUTABILITY CONTRACT
 * ---------------------
 * All `with*()` methods return a new instance; the original is never
 * modified. Implementations MUST be PHP 8.4 readonly classes or
 * enforce immutability through constructor-only assignment.
 *
 * Preconditions: index() is stable for the lifetime of the record; checkpoints
 * resume by it.
 *
 * Thread-safety: implementations must be immutable: every withX() returns a
 * new record.
 *
 * Side effects: none; the with*() methods return new records.
 *
 * ARFA 1.3 ALIGNMENT
 * ------------------
 * - P1 (Immutable State Transformation): each stage produces a new record
 * - Tags carry routing/enrichment hints: data, not runtime adaptation
 *   (P3 requires Level 2; DataFlow is Level 1)
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 *
 * $record = new ImmutableRecord(0, ['email' => 'ANA@example.com']);   // a DataRecord
 *
 * $clean = $record->withPayload(['email' => 'ana@example.com'])->withTag('normalized');
 * $rejected = $clean->withDeadLetter('unknown customer');
 *
 * assert($record->payload() === ['email' => 'ANA@example.com']);   // the original is untouched
 * assert($rejected->isDeadLetter() && $rejected->tags() === ['normalized', 'dead-letter']);
 * ```
 *
 * References: SPEC-001 §3 (contracts); ADR-001.
 *
 * @since 4.0.0
 *
 * @api
 */
interface DataRecord
{
    /** Source-assigned monotonic sequence number (0-based). */
    public function index(): int;

    /**
     * Tag set for routing, lineage and dead-letter marking (no duplicates).
     *
     * @return list<string>
     */
    public function tags(): array;

    /** The typed payload; may be any PHP value. */
    public function payload(): mixed;

    /** True when this record has been marked as a dead-letter entry. */
    public function isDeadLetter(): bool;

    /** Return a new instance with the given payload replacing the current one. */
    public function withPayload(mixed $payload): static;

    /** Return a new instance with the given tag appended. */
    public function withTag(string $tag): static;

    /** Return a new instance marked as a dead-letter entry with a reason. */
    public function withDeadLetter(string $reason): static;

    /** Return the dead-letter reason or null if not a dead-letter. */
    public function deadLetterReason(): ?string;
}
