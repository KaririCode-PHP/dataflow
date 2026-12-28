<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Schema;

use KaririCode\DataFlow\Contract\DataRecord;

/**
 * Outcome of applying a PipelineSchema to one record.
 *
 * When valid, $record carries the coerced payload; when invalid, $record
 * is the untouched input so the original data reaches the dead-letter
 * queue for triage.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; safe to share between runs and workers.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Schema\PipelineSchema;
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 *
 * $schema = PipelineSchema::define()->column('age', SchemaType::Integer);
 *
 * $result = $schema->apply(new ImmutableRecord(0, ['age' => 'thirty']));
 *
 * assert(!$result->isValid() && $result->fields() === ['age']);
 * assert(str_contains($result->reason(), 'cannot coerce to integer'));
 * ```
 *
 * References: SPEC-001 §8 (schema).
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class SchemaResult
{
    /** @param list<SchemaViolation> $violations */
    public function __construct(
        public DataRecord $record,
        public array $violations = [],
    ) {}

    public function isValid(): bool
    {
        return $this->violations === [];
    }

    /**
     * The fields the violations name, each once, in the order they broke.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return array_values(array_unique(array_map(
            static fn(SchemaViolation $v): string => $v->field,
            $this->violations,
        )));
    }

    /** All violations joined as one dead-letter reason. */
    public function reason(): string
    {
        return implode('; ', array_map(
            static fn(SchemaViolation $v): string => $v->toString(),
            $this->violations,
        ));
    }
}
