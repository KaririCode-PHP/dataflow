<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Enum\StageOutcome;

/**
 * Immutable outcome of a single stage execution.
 *
 * StageResult bundles the (possibly transformed) record, the flow
 * directive, and an optional diagnostic message.
 *
 * FACTORY METHODS
 * ---------------
 * Use the static factories rather than the constructor for readable code:
 *
 *   StageResult::continue($transformedRecord)
 *   StageResult::skip($record, reason: 'invalid country code')
 *   StageResult::deadLetter($record, reason: 'schema violation')
 *   StageResult::stop($record)
 *
 * Preconditions: reasons are free text; DataFlow's own reasons never echo
 * record values (E-047).
 *
 * Thread-safety: immutable; safe to share between runs and workers.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\StageResult;
 *
 * $record = new ImmutableRecord(0, ['email' => '']);
 *
 * $result = StageResult::deadLetter($record, 'empty email');
 *
 * assert($result->isDropped() && !$result->isTerminal());
 * assert($result->record->deadLetterReason() === 'empty email');
 * assert(StageResult::continue($record)->isContinue());
 * ```
 *
 * References: Railway Oriented Programming (Wlaschin).
 *
 * @see https://fsharpforfunandprofit.com/rop/
 * @since 4.0.0
 *
 * @api
 */
final readonly class StageResult
{
    private function __construct(
        public DataRecord $record,
        public StageOutcome $outcome,
        public ?string $reason = null,
    ) {}

    // ── Static factories ─────────────────────────────────────────────────

    public static function continue(DataRecord $record): self
    {
        return new self($record, StageOutcome::Continue);
    }

    public static function skip(DataRecord $record, string $reason = ''): self
    {
        return new self(record: $record, outcome: StageOutcome::Skip, reason: $reason === '' ? null : $reason);
    }

    public static function deadLetter(DataRecord $record, string $reason): self
    {
        return new self(
            record: $record->withDeadLetter($reason),
            outcome: StageOutcome::DeadLetter,
            reason: $reason,
        );
    }

    public static function stop(DataRecord $record, string $reason = ''): self
    {
        return new self(record: $record, outcome: StageOutcome::Stop, reason: $reason === '' ? null : $reason);
    }

    // ── Convenience predicates ───────────────────────────────────────────

    public function isContinue(): bool
    {
        return $this->outcome === StageOutcome::Continue;
    }

    public function isTerminal(): bool
    {
        return $this->outcome === StageOutcome::Stop;
    }

    public function isDropped(): bool
    {
        return $this->outcome === StageOutcome::Skip
            || $this->outcome === StageOutcome::DeadLetter;
    }
}
