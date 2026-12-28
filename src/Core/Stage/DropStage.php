<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Removes the declared fields from the record payload.
 *
 * All other fields are preserved. If the payload is not an array
 * the record passes through unchanged.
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
 * use KaririCode\DataFlow\Core\Stage\DropStage;
 *
 * $user = new ImmutableRecord(0, ['name' => 'Ana', 'password' => 's3cr3t', 'token' => 'abc']);
 *
 * $result = DropStage::fields('password', 'token')->process($user);
 *
 * assert($result->record->payload() === ['name' => 'Ana']);
 * ```
 *
 * References: Enterprise Integration Patterns, Content Filter.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/ContentFilter.html
 * @since 4.1.0
 *
 * @api
 */
final class DropStage implements Stage
{
    /** @param string[] $fields */
    public function __construct(
        private readonly array  $fields,
        private readonly string $stageName = 'drop',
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

        $kept = array_diff_key($payload, array_flip($this->fields));

        return StageResult::continue($record->withPayload($kept));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
