<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Exception\StageException;

/**
 * Transform record payloads using a mapping closure.
 *
 * The mapper receives the current payload and returns a new one.
 * The original record is never mutated; a new ImmutableRecord is produced.
 *
 * Preconditions: the mapper returns the new payload; an exception it throws
 * becomes StageException (DF_5111) and follows the ErrorPolicy.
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
 * use KaririCode\DataFlow\Core\Stage\MapStage;
 *
 * $stage = new MapStage(static fn(array $u): array => [...$u, 'email' => strtolower($u['email'])]);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['email' => 'ANA@Example.com']));
 *
 * assert($result->record->payload() === ['email' => 'ana@example.com']);
 * ```
 *
 * References: Enterprise Integration Patterns, Message Translator.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/MessageTranslator.html
 * @since 4.0.0
 *
 * @api
 */
final class MapStage implements Stage
{
    /** @var \Closure(mixed): mixed */
    private readonly \Closure $mapper;

    /** @param callable(mixed): mixed $mapper */
    public function __construct(
        callable $mapper,
        private readonly string $stageName = 'map',
    ) {
        $this->mapper = \Closure::fromCallable($mapper);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        try {
            $newPayload = ($this->mapper)($record->payload());
        } catch (\Throwable $e) {
            throw StageProcessingFailedException::onRecord(stageName: $this->stageName, recordIndex: $record->index(), cause: $e);
        }

        return StageResult::continue($record->withPayload($newPayload));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
