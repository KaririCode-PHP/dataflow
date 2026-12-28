<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\StageConfigurationException;

/**
 * Stage adapter for kariricode/normalizer, in either direction (ADR-008).
 *
 * normalize() or denormalize() is called with the payload and the rules;
 * the result may be an array, a 4.x NormalizationResult exposing
 * $normalizedData, its 3.1 getter getNormalizedData() or getData().
 * Non-array payloads pass through unchanged. $onFailure applies to engine
 * exceptions; Fail halts the run (DF_5110).
 *
 * Preconditions: the normalizer exposes normalize(array $data, array $rules),
 * or denormalize() for the reverse direction (DF_5112).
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
 * use KaririCode\DataFlow\Integration\NormalizerBridge;
 *
 * $normalizer = new class {
 *     public function normalize(array $data, array $rules): array
 *     {
 *         return [...$data, 'phone' => preg_replace('/\D/', '', $data['phone'])];
 *     }
 * };
 * $stage = NormalizerBridge::normalize($normalizer, ['phone' => ['digits']]);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['phone' => '(88) 99999-0000']));
 *
 * assert($result->record->payload() === ['phone' => '88999990000']);
 * ```
 *
 * References: SPEC-001 §15 (ecosystem bridges); ADR-008.
 *
 * @since 4.0.0
 *
 * @api
 */
final class NormalizerBridge implements Stage
{
    /** @param array<string, list<string>> $fieldRules */
    public function __construct(
        private readonly object      $normalizer,
        private readonly array       $fieldRules  = [],
        private readonly bool        $denormalize = false,
        private readonly ErrorPolicy $onFailure   = ErrorPolicy::DeadLetter,
    ) {
        $method = $denormalize ? 'denormalize' : 'normalize';

        if (!method_exists($normalizer, $method)) {
            throw StageConfigurationException::normalizerMethodMissing($this->name(), $method);
        }
    }

    /** @param array<string, list<string>> $fieldRules */
    public static function normalize(object $normalizer, array $fieldRules = []): self
    {
        return new self(normalizer: $normalizer, fieldRules: $fieldRules, denormalize: false);
    }

    /** @param array<string, list<string>> $fieldRules */
    public static function denormalize(object $normalizer, array $fieldRules = []): self
    {
        return new self(normalizer: $normalizer, fieldRules: $fieldRules, denormalize: true);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            return StageResult::continue($record);
        }

        $method = $this->denormalize ? 'denormalize' : 'normalize';

        try {
            $result = $this->normalizer->{$method}($payload, $this->fieldRules);
        } catch (\Throwable $e) {
            return PolicyRouter::failure(policy: $this->onFailure, stage: $this->name(), record: $record, cause: $e);
        }

        return StageResult::continue($record->withPayload(PolicyRouter::payloadOf(result: $result, stage: $this->name(), method: $method, field: 'normalizedData')));
    }

    #[\Override]
    public function name(): string
    {
        return $this->denormalize ? 'denormalizer' : 'normalizer';
    }
}
