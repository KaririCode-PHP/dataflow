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
 * Turns rows into objects (hydrate) or objects into rows (extract) with an object normalizer.
 *
 * hydrate() calls denormalize($row, $class) on array payloads; extract()
 * calls normalize($object) on object payloads. Both shapes are the public
 * API of kariricode/normalizer's AttributeNormalizer and of Symfony's
 * Serializer normalizers. This is the boundary step of an ETL flow (a
 * FieldSetMapper in Spring Batch terms); object → object mapping in between
 * is MapperBridge's job (ADR-017). Normalizer exceptions and payloads of
 * the wrong shape follow $onFailure.
 *
 * Preconditions: the normalizer exposes denormalize(array $data, string
 * $class) for hydrate() or normalize(object $object) for extract(), and
 * the class exists (DF_5112).
 *
 * Thread-safety: no state of its own; as safe as the normalizer.
 *
 * Side effects: none of its own; the normalizer's side effects apply.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Integration\ObjectNormalizerBridge;
 *
 * final class CustomerRow
 * {
 *     public function __construct(public string $name = '') {}
 * }
 * $normalizer = new class {
 *     public function denormalize(array $data, string $class): object
 *     {
 *         return new $class(...$data);
 *     }
 * };
 * $stage = ObjectNormalizerBridge::hydrate($normalizer, CustomerRow::class);
 *
 * $result = $stage->process(new ImmutableRecord(0, ['name' => 'Ana']));
 *
 * assert($result->record->payload()->name === 'Ana');
 * ```
 *
 * References: kariricode/normalizer README (object ↔ array bridge); Spring
 * Batch FieldSetMapper.
 *
 * @see https://docs.spring.io/spring-batch/reference/readers-and-writers/flat-files/file-item-reader.html
 * @since 5.1.0
 *
 * @api
 */
final readonly class ObjectNormalizerBridge implements Stage
{
    /** @param class-string|null $class null extracts, a class hydrates */
    private function __construct(
        private object $normalizer,
        private ?string $class,
        private ErrorPolicy $onFailure,
    ) {}

    /** @param class-string $class */
    public static function hydrate(object $normalizer, string $class, ErrorPolicy $onFailure = ErrorPolicy::DeadLetter): self
    {
        if (!method_exists($normalizer, 'denormalize') || !class_exists($class)) {
            throw StageConfigurationException::denormalizerMissing('hydrate');
        }

        return new self(normalizer: $normalizer, class: $class, onFailure: $onFailure);
    }

    public static function extract(object $normalizer, ErrorPolicy $onFailure = ErrorPolicy::DeadLetter): self
    {
        if (!method_exists($normalizer, 'normalize')) {
            throw StageConfigurationException::objectNormalizerMissing('extract');
        }

        return new self(normalizer: $normalizer, class: null, onFailure: $onFailure);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();

        if ($this->class === null && !is_object($payload)) {
            return PolicyRouter::invalid(policy: $this->onFailure, record: $record, error: InvalidRecordException::payloadNotAnObject(stageName: $this->name(), recordIndex: $record->index(), payload: $payload));
        }

        if ($this->class !== null && !is_array($payload)) {
            return PolicyRouter::invalid(policy: $this->onFailure, record: $record, error: InvalidRecordException::payloadNotAnArray(stageName: $this->name(), recordIndex: $record->index(), payload: $payload));
        }

        try {
            $converted = $this->class === null
                ? $this->normalizer->normalize($payload)
                : $this->normalizer->denormalize($payload, $this->class);
        } catch (\Throwable $e) {
            return PolicyRouter::failure(policy: $this->onFailure, stage: $this->name(), record: $record, cause: $e);
        }

        $valid = $this->class === null ? is_array($converted) : $converted instanceof $this->class;

        if (!$valid) {
            throw StageConfigurationException::normalizerResultUnsupported($this->name(), $converted);
        }

        return StageResult::continue($record->withPayload($converted));
    }

    #[\Override]
    public function name(): string
    {
        return $this->class === null ? 'extract' : 'hydrate';
    }
}
