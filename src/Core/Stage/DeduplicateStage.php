<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\StatefulStage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageConfigurationException;

/**
 * Drop records whose fingerprint was already seen in the current run.
 *
 * Fingerprints live in a hash set (O(1) average lookup). byField() and
 * byFields() fingerprint with serialize(), so they are type-aware (1 and
 * '1' differ, null and '' differ) and collision-free for arrays; a
 * missing field fingerprints as null, so records lacking the field are
 * deduplicated among themselves, as SQL DISTINCT treats NULLs as equal.
 *
 * CAPACITY
 * --------
 * At most $capacity fingerprints are tracked (default 1M, roughly 60-80
 * MB). Once saturated, new fingerprints are no longer remembered and the
 * stage stops guaranteeing uniqueness for them; isSaturated() exposes
 * this so callers can alert on it.
 *
 * SCOPE
 * -----
 * Intra-run only: the executor calls reset() before each run. For
 * cross-run deduplication consult a persistent store in the closure.
 *
 * Preconditions: the fingerprint is a pure function returning a scalar key;
 * capacity >= 1 (DF_5112). Past capacity, new fingerprints are no longer
 * remembered, so their later duplicates pass through.
 *
 * Thread-safety: holds per-run state that the executor clears with reset()
 * before each run; one run at a time per instance.
 *
 * Side effects: keeps the fingerprints seen in the current run; reset()
 * clears them.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 *    DeduplicateStage::byField('email')
 *    new DeduplicateStage(fn(array $p): string => strtolower($p['email']))
 *
 * References: Enterprise Integration Patterns, Idempotent Receiver.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/IdempotentReceiver.html
 * @since 4.0.0
 *
 * @api
 */
final class DeduplicateStage implements StatefulStage
{
    /** @var \Closure(mixed): (string|int) */
    private readonly \Closure $fingerprint;

    /** @var array<string|int, true> */
    private array $seen = [];
    private int $seenCount = 0;

    /** @param callable(mixed): (string|int) $fingerprint */
    public function __construct(
        callable $fingerprint,
        private readonly string $stageName = 'deduplicate',
        private readonly int $capacity = 1_000_000,
    ) {
        if ($capacity < 1) {
            throw StageConfigurationException::invalidConfiguration($stageName, "capacity must be >= 1, got {$capacity}");
        }

        $this->fingerprint = $fingerprint(...);
    }

    // ── Factory helpers ──────────────────────────────────────────────────

    /** Deduplicate by one payload field (type-aware). */
    public static function byField(string $field): self
    {
        return self::byFields($field);
    }

    /** Deduplicate by the combination of several payload fields (type-aware). */
    public static function byFields(string ...$fields): self
    {
        $fields = array_values($fields);

        if ($fields === []) {
            throw StageConfigurationException::invalidConfiguration('deduplicate', 'at least one field is required');
        }

        return new self(
            fingerprint: static function (mixed $payload) use ($fields): string {
                $values = [];
                foreach ($fields as $field) {
                    $values[] = is_array($payload) ? ($payload[$field] ?? null) : null;
                }

                return serialize($values);
            },
            stageName: 'deduplicate:' . implode('+', $fields),
        );
    }

    // ── Stage ────────────────────────────────────────────────────────────

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $key = ($this->fingerprint)($record->payload());

        if (isset($this->seen[$key])) {
            return StageResult::skip($record, 'duplicate fingerprint');
        }

        if ($this->seenCount < $this->capacity) {
            $this->seen[$key] = true;
            ++$this->seenCount;
        }

        return StageResult::continue($record);
    }

    #[\Override]
    public function reset(): void
    {
        $this->seen      = [];
        $this->seenCount = 0;
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }

    public function seenCount(): int
    {
        return $this->seenCount;
    }

    public function isSaturated(): bool
    {
        return $this->seenCount >= $this->capacity;
    }
}
