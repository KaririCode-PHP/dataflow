<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\Contract\Result\TransformationResult;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Stage adapter for kariricode/transformer (duck-typed, ADR-008).
 *
 * Calls transform($payload, $rules) and replaces the payload with the result,
 * which may be a kariricode/contract TransformationResult (transformer 3.2 and later), a
 * result exposing $transformed (transformer 3.0 and 3.1), an array, a result exposing
 * $transformedData, its getter or getData(); any other shape raises StageException (DF_5112) rather than silently keeping the
 * original payload. Non-array payloads pass through unchanged (field rules
 * do not apply to scalars).
 *
 * $onFailure applies to engine exceptions; Fail halts the run (DF_5110)
 * regardless of the pipeline ErrorPolicy.
 *
 * Preconditions: the engine exposes transform(array $data, array $rules)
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
 * use KaririCode\DataFlow\Integration\TransformerBridge;
 *
 * $transformer = new class {
 *     public function transform(array $data, array $rules): array
 *     {
 *         return [...$data, 'name' => ucwords($data['name'])];
 *     }
 * };
 * $stage = new TransformerBridge($transformer, ['name' => ['title']]);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['name' => 'ana lima']));
 *
 * assert($result->record->payload() === ['name' => 'Ana Lima']);
 * ```
 *
 * References: SPEC-001 §15 (ecosystem bridges); ADR-008.
 *
 * @since 4.0.0
 *
 * @api
 */
final class TransformerBridge implements Stage
{
    /** @param array<string, list<string>> $fieldRules */
    public function __construct(
        private readonly object      $transformer,
        private readonly array       $fieldRules = [],
        private readonly ErrorPolicy $onFailure  = ErrorPolicy::DeadLetter,
        private readonly string      $stageName  = 'transformer',
    ) {
        if (!method_exists($transformer, 'transform')) {
            throw StageConfigurationException::transformerMethodMissing($stageName);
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
            $result = $this->transformer->transform($payload, $this->fieldRules);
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
     * The transformed data: through the kariricode/contract TransformationResult first,
     * then the `$transformed` property transformer 3.0.0 and later expose without
     * the contract, then the names of the engines before it (ADR-008).
     *
     * @return array<array-key, mixed>
     */
    private static function payloadOf(mixed $result, string $stage): array
    {
        if ($result instanceof TransformationResult) {
            return $result->transformed;
        }

        $data = is_object($result) && property_exists($result, 'transformed') ? $result->transformed : null;

        return is_array($data) ? $data : PolicyRouter::payloadOf(result: $result, stage: $stage, method: 'transform', field: 'transformedData');
    }
}
