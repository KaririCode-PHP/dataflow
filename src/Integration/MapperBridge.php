<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Integration;

use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\StageConfigurationException;

/**
 * Maps each object payload to another class through an object mapper (object → object).
 *
 * Calls map($payload, $targetClass), the public API of kariricode/mapper's
 * AttributeMapper and of Symfony's ObjectMapper, and makes the mapped object
 * the new payload. A returned MappingResult is unwrapped through its $target
 * property (4.x) or getTarget() (3.1). Rows are not mapped: arrays become
 * objects with ObjectNormalizerBridge::hydrate() and go back with
 * ObjectNormalizerBridge::extract() (ADR-017). Mapper exceptions and
 * non-object payloads follow $onFailure.
 *
 * Preconditions: the mapper exposes map(object $source, string $targetClass)
 * and the target class exists (DF_5112). Since 5.1.0 a null target class is
 * refused: object → array is ObjectNormalizerBridge::extract().
 *
 * Thread-safety: no state of its own; as safe as the mapper.
 *
 * Side effects: none of its own; the mapper's side effects apply.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Integration\MapperBridge;
 *
 * final class Customer
 * {
 *     public function __construct(public string $name = '') {}
 * }
 * $mapper = new class {
 *     public function map(object $source, string $target): object
 *     {
 *         return new $target($source->full_name);
 *     }
 * };
 * $stage = new MapperBridge($mapper, Customer::class);
 *
 * $result = $stage->process(new ImmutableRecord(0, (object) ['full_name' => 'Ana Lima']));
 *
 * assert($result->record->payload()->name === 'Ana Lima');
 * ```
 *
 * References: kariricode/mapper README (object ↔ object bridge); Symfony
 * ObjectMapper; Spring Batch ItemProcessor.
 *
 * @see https://symfony.com/doc/current/object_mapper.html
 * @since 4.0.0
 *
 * @api
 */
final readonly class MapperBridge implements Stage
{
    /** @var class-string */
    private string $targetClass;

    /** @param class-string|null $targetClass */
    public function __construct(
        private object $mapper,
        ?string $targetClass = null,
        private ErrorPolicy $onFailure = ErrorPolicy::DeadLetter,
        private string $stageName = 'mapper',
    ) {
        if (!method_exists($mapper, 'map')) {
            throw StageConfigurationException::mapperMethodMissing($stageName);
        }

        if ($targetClass === null || !class_exists($targetClass)) {
            throw StageConfigurationException::mapperTargetClassMissing($stageName);
        }

        $this->targetClass = $targetClass;
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if (!is_object($payload)) {
            return PolicyRouter::invalid(policy: $this->onFailure, record: $record, error: InvalidRecordException::mapperNeedsAnObject(stageName: $this->stageName, recordIndex: $record->index(), payload: $payload));
        }

        try {
            $result = $this->mapper->map($payload, $this->targetClass);
        } catch (\Throwable $e) {
            return PolicyRouter::failure(policy: $this->onFailure, stage: $this->stageName, record: $record, cause: $e);
        }

        return StageResult::continue($record->withPayload($this->mappedObject($result)));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }

    /** The mapped object itself (Symfony), or the target of a MappingResult (kariricode). */
    private function mappedObject(mixed $result): object
    {
        $target = match (true) {
            $result instanceof $this->targetClass                    => $result,
            is_object($result) && property_exists($result, 'target') => $result->target,
            is_object($result) && method_exists($result, 'getTarget') => $result->getTarget(),
            default                                                  => null,
        };

        if (!is_object($target) || !$target instanceof $this->targetClass) {
            throw StageConfigurationException::mapperResultUnsupported($this->stageName, $result);
        }

        return $target;
    }
}
