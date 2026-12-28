<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Schema;

/**
 * Describes a single schema constraint violation for a record field.
 *
 * Preconditions: none; $actual keeps the offending value for callers, and
 * DataFlow's own messages carry only the field and the rule (E-047).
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
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 * use KaririCode\DataFlow\Core\Schema\SchemaViolation;
 *
 * $violation = SchemaViolation::typeMismatch('age', SchemaType::Integer, 'thirty');
 *
 * assert($violation->field === 'age' && $violation->actual === 'thirty');
 * assert($violation->toString() === 'schema:age — expected integer, got string');
 * ```
 *
 * References: SPEC-001 §8 (schema).
 *
 * @since 4.1.0
 *
 * @api
 */
final readonly class SchemaViolation
{
    public function __construct(
        public string $field,
        public string $reason,
        public mixed  $actual = null,
    ) {}

    public function toString(): string
    {
        return "schema:{$this->field} — {$this->reason}";
    }

    public static function missing(string $field): self
    {
        return new self($field, "required field is absent");
    }

    public static function nonNullable(string $field, mixed $actual): self
    {
        return new self(field: $field, reason: "non-nullable field received null", actual: $actual);
    }

    public static function typeMismatch(string $field, SchemaType $expected, mixed $actual): self
    {
        $got = get_debug_type($actual);
        return new self(field: $field, reason: "expected {$expected->label()}, got {$got}", actual: $actual);
    }

    public static function notAnArray(mixed $actual): self
    {
        $got = get_debug_type($actual);
        return new self(field: '*', reason: "payload must be an array, got {$got}", actual: $actual);
    }

    public static function coercionFailed(string $field, SchemaType $target, mixed $actual): self
    {
        return new self(field: $field, reason: "cannot coerce to {$target->label()}", actual: $actual);
    }
}
