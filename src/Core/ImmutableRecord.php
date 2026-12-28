<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Contract\DataRecord;

/**
 * PHP 8.4 readonly implementation of DataRecord.
 *
 * All mutations produce a new instance. The original record is never
 * modified — guaranteed by the readonly modifier on all properties.
 *
 * CONSTRUCTION
 * ------------
 * Records are created by source adapters or by stage transformations.
 * Pipeline consumers should never construct ImmutableRecord directly;
 * use $record->withPayload(), $record->withTag(), etc. instead.
 *
 * Preconditions: arrays and scalars in the payload are copied by value;
 * objects are shared, so they must be immutable themselves for the record to
 * be.
 *
 * Thread-safety: immutable; safe to share between runs and workers.
 *
 * Side effects: none; the with*() methods return new records.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 *
 * $record = new ImmutableRecord(0, ['email' => 'ANA@example.com']);
 *
 * $normalized = $record->withPayload(['email' => 'ana@example.com'])->withTag('normalized');
 *
 * assert($record->payload()['email'] === 'ANA@example.com');
 * assert($normalized->hasTag('normalized') && !$record->hasTag('normalized'));
 * ```
 *
 * References: ADR-001.
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ImmutableRecord implements DataRecord
{
    public const string DEAD_LETTER_TAG = 'dead-letter';

    /** @param list<string> $tags */
    public function __construct(
        private int $index,
        private mixed $payload,
        private array $tags = [],
        private ?string $deadLetterReason = null,
    ) {}

    // ── DataRecord ───────────────────────────────────────────────────────

    #[\Override]
    public function index(): int
    {
        return $this->index;
    }

    /** @return list<string> */
    #[\Override]
    public function tags(): array
    {
        return $this->tags;
    }

    #[\Override]
    public function payload(): mixed
    {
        return $this->payload;
    }

    #[\Override]
    public function isDeadLetter(): bool
    {
        return $this->deadLetterReason !== null;
    }

    #[\Override]
    public function deadLetterReason(): ?string
    {
        return $this->deadLetterReason;
    }

    #[\Override]
    public function withPayload(mixed $payload): static
    {
        return new self(index: $this->index, payload: $payload, tags: $this->tags, deadLetterReason: $this->deadLetterReason);
    }

    /** Tags are a set: adding an existing tag returns an equal record. */
    #[\Override]
    public function withTag(string $tag): static
    {
        if (in_array($tag, $this->tags, strict: true)) {
            return $this;
        }

        return new self(index: $this->index, payload: $this->payload, tags: [...$this->tags, $tag], deadLetterReason: $this->deadLetterReason);
    }

    /** Marks the record as dead-lettered; the 'dead-letter' tag is added once. */
    #[\Override]
    public function withDeadLetter(string $reason): static
    {
        $tags = in_array(self::DEAD_LETTER_TAG, $this->tags, strict: true)
            ? $this->tags
            : [...$this->tags, self::DEAD_LETTER_TAG];

        return new self(index: $this->index, payload: $this->payload, tags: $tags, deadLetterReason: $reason);
    }

    // ── Convenience ──────────────────────────────────────────────────────

    public function hasTag(string $tag): bool
    {
        return in_array($tag, $this->tags, strict: true);
    }
}
