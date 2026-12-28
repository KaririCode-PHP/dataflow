<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Renames payload fields according to a mapping.
 *
 * Only fields present in both the payload and the mapping are renamed.
 * Fields absent from the mapping are preserved as-is.
 * Field ordering in the resulting payload follows original insertion order.
 *
 * Preconditions: a rename must not overwrite an existing field (DF_5111).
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
 * use KaririCode\DataFlow\Core\Stage\RenameStage;
 *
 * $stage = RenameStage::map(['first_name' => 'name', 'email_address' => 'email']);
 * $row = ['first_name' => 'Ana', 'email_address' => 'ana@example.com'];
 *
 * $result = $stage->process(new ImmutableRecord(0, $row));
 *
 * assert($result->record->payload() === ['name' => 'Ana', 'email' => 'ana@example.com']);
 * ```
 *
 * References: Enterprise Integration Patterns, Message Translator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/MessageTranslator.html
 * @since 4.1.0
 *
 * @api
 */
final class RenameStage implements Stage
{
    /**
     * @param array<string, string> $map  ['old_name' => 'new_name']
     */
    public function __construct(
        private readonly array  $map,
        private readonly string $stageName = 'rename',
    ) {}

    /** @param array<string, string> $map */
    public static function map(array $map): self
    {
        return new self($map);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            return StageResult::continue($record);
        }

        $renamed = [];
        foreach ($payload as $key => $value) {
            $target = is_string($key) ? ($this->map[$key] ?? $key) : $key;

            if (array_key_exists($target, $renamed)) {
                throw InvalidRecordException::renameWouldOverwrite(stageName: $this->stageName, recordIndex: $record->index(), field: (string) $target);
            }

            $renamed[$target] = $value;
        }

        return StageResult::continue($record->withPayload($renamed));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
