<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Retains only the declared fields from the record payload.
 *
 * Fields not in the selection list are dropped silently.
 * If the payload is not an array the record passes through unchanged.
 *
 * Preconditions: none; non-array payloads pass through unchanged.
 *
 * Thread-safety: no mutable state, only configuration; reusable across runs.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Stage\SelectStage;
 *
 * $user = new ImmutableRecord(0, ['name' => 'Ana', 'email' => 'ana@example.com', 'token' => 'abc']);
 *
 * $result = SelectStage::fields('name', 'email')->process($user);
 *
 * assert($result->record->payload() === ['name' => 'Ana', 'email' => 'ana@example.com']);
 * ```
 *
 * References: Enterprise Integration Patterns, Content Filter.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/ContentFilter.html
 * @since 4.1.0
 *
 * @api
 */
final class SelectStage implements Stage
{
    /** @param string[] $fields */
    public function __construct(
        private readonly array  $fields,
        private readonly string $stageName = 'select',
    ) {}

    public static function fields(string ...$fields): self
    {
        return new self(array_values($fields));
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            return StageResult::continue($record);
        }

        // Output follows the declared field order (SQL SELECT semantics),
        // which fixes column order for CSV/XML sinks. Absent fields are omitted.
        $selected = [];
        foreach ($this->fields as $field) {
            if (array_key_exists($field, $payload)) {
                $selected[$field] = $payload[$field];
            }
        }

        return StageResult::continue($record->withPayload($selected));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
