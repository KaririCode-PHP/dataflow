<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Exception\InvalidRecordException;

/**
 * Validate payloads with a callable and route invalid records by policy.
 *
 * VALIDATOR RESULT CONTRACT
 * -------------------------
 * - true or []           → valid
 * - false                → invalid ("validation failed")
 * - non-empty string     → invalid, the string is the reason
 * - non-empty array      → invalid, messages joined ("field: msg; ...")
 * Any other return type raises StageException (DF_5112).
 *
 * POLICY
 * ------
 * The stage policy decides what an invalid record means and takes
 * precedence over the pipeline ErrorPolicy: Fail halts the run with
 * PipelineException (DF_5110); Skip drops the record; DeadLetter routes it
 * to the dead-letter queue. For kariricode/validator rule sets use
 * ValidatorBridge.
 *
 * Preconditions: the validator returns true or [] (valid), false, a message,
 * or a list of messages; any other result raises DF_5112.
 *
 * Thread-safety: no mutable state of its own; reusable across runs. With a
 * RetryPolicy the callable may run again for the same record, so it should be
 * side-effect free.
 *
 * Side effects: none of its own; the callable's side effects apply.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\ValidateStage;
 * use KaririCode\DataFlow\Enum\StageOutcome;
 *
 * $stage = new ValidateStage(
 *     static fn(array $user): bool|string => isset($user['email']) ?: 'email is required',
 * );
 *
 * $result = $stage->process(new ImmutableRecord(0, ['name' => 'Ana']));
 *
 * assert($result->outcome === StageOutcome::DeadLetter);
 * assert($result->record->deadLetterReason() === 'email is required');
 * ```
 *
 * References: SPEC-001 §9 (stages).
 *
 * @since 4.0.0
 *
 * @api
 */
final class ValidateStage implements Stage
{
    /** @var \Closure(mixed): mixed */
    private readonly \Closure $validator;

    /** @param callable(mixed): (bool|string|array<array-key, mixed>) $validator */
    public function __construct(
        callable $validator,
        private readonly ErrorPolicy $policy = ErrorPolicy::DeadLetter,
        private readonly string $stageName = 'validate',
    ) {
        $this->validator = $validator(...);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $violations = $this->violationsOf(($this->validator)($record->payload()));

        if ($violations === []) {
            return StageResult::continue($record);
        }

        return match ($this->policy) {
            ErrorPolicy::Fail       => throw StageFailedException::halted(
                $this->stageName,
                InvalidRecordException::violations(stageName: $this->stageName, recordIndex: $record->index(), violations: $violations),
            ),
            ErrorPolicy::Skip       => StageResult::skip($record, implode('; ', $violations)),
            ErrorPolicy::DeadLetter => StageResult::deadLetter($record, implode('; ', $violations)),
        };
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Empty when the record is valid; otherwise what the validator reported, one entry per field.
     *
     * @return list<string>
     */
    private function violationsOf(mixed $result): array
    {
        return match (true) {
            $result === true, $result === []  => [],
            $result === false                 => ['validation failed'],
            is_string($result)                => [$result !== '' ? $result : 'validation failed'],
            is_array($result)                 => $this->flatten($result),
            default                           => throw StageConfigurationException::validatorResultUnsupported($this->stageName, $result),
        };
    }

    /**
     * @param  array<array-key, mixed> $errors
     * @return list<string>
     */
    private function flatten(array $errors): array
    {
        $parts = [];

        foreach ($errors as $field => $messages) {
            $text = is_array($messages)
                ? implode(', ', array_map(static fn(mixed $m): string => is_scalar($m) ? (string) $m : get_debug_type($m), $messages))
                : (is_scalar($messages) ? (string) $messages : get_debug_type($messages));

            $parts[] = is_string($field) ? "{$field}: {$text}" : $text;
        }

        return $parts;
    }
}
