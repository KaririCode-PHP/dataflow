<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\Contract\Result\SanitizationResult;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Stage adapter for kariricode/sanitizer (duck-typed, ADR-008).
 *
 * Calls sanitize($payload, $rules) and replaces the payload with the result,
 * which may be a kariricode/contract SanitizationResult (sanitizer 2.2 and later), a
 * result exposing $sanitized (sanitizer 2.0 and 2.1), an array, a result exposing
 * $sanitizedData, its getter or getData(); any other shape raises StageException (DF_5112) rather than silently keeping the
 * original payload. Non-array payloads pass through unchanged (field rules
 * do not apply to scalars).
 *
 * $onFailure applies to engine exceptions; Fail halts the run (DF_5110)
 * regardless of the pipeline ErrorPolicy.
 *
 * Preconditions: the engine exposes sanitize(array $data, array $rules)
 * (DF_5112).
 *
 * Thread-safety: no state of its own; the wrapped engine decides its own
 * thread-safety.
 *
 * Side effects: none of its own; the engine's side effects apply.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Integration\SanitizerBridge;
 *
 * $sanitizer = new class {
 *     public function sanitize(array $data, array $rules): array
 *     {
 *         return array_map(trim(...), $data);
 *     }
 * };
 * $stage = new SanitizerBridge($sanitizer, ['email' => ['trim']]);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['email' => ' ana@example.com ']));
 *
 * assert($result->record->payload() === ['email' => 'ana@example.com']);
 * ```
 *
 * References: SPEC-001 §15 (ecosystem bridges); ADR-008.
 *
 * @since 4.0.0
 *
 * @api
 */
final class SanitizerBridge implements Stage
{
    /** @param array<string, list<string>> $fieldRules */
    public function __construct(
        private readonly object      $sanitizer,
        private readonly array       $fieldRules = [],
        private readonly ErrorPolicy $onFailure  = ErrorPolicy::DeadLetter,
        private readonly string      $stageName  = 'sanitizer',
    ) {
        if (!method_exists($sanitizer, 'sanitize')) {
            throw StageConfigurationException::sanitizerMethodMissing($stageName);
        }
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            return StageResult::continue($record);
        }

        try {
            $result = $this->sanitizer->sanitize($payload, $this->fieldRules);
        } catch (\Throwable $e) {
            return PolicyRouter::failure(policy: $this->onFailure, stage: $this->stageName, record: $record, cause: $e);
        }

        return StageResult::continue(
            $record->withPayload(self::payloadOf($result, $this->stageName)),
        );
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * The sanitized data: through the kariricode/contract SanitizationResult first,
     * then the `$sanitized` property sanitizer 2.0.0 and later expose without
     * the contract, then the names of the engines before it (ADR-008).
     *
     * @return array<array-key, mixed>
     */
    private static function payloadOf(mixed $result, string $stage): array
    {
        if ($result instanceof SanitizationResult) {
            return $result->sanitized;
        }

        $data = is_object($result) && property_exists($result, 'sanitized') ? $result->sanitized : null;

        return is_array($data) ? $data : PolicyRouter::payloadOf(result: $result, stage: $stage, method: 'sanitize', field: 'sanitizedData');
    }
}
