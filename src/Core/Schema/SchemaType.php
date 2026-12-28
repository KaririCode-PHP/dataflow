<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Schema;

/**
 * Supported column types in a PipelineSchema.
 *
 * Pure enum (no backing type) per Spec V4.0 §4.2.
 * Backed values are reserved for external contracts (DB, API, wire);
 * SchemaType is internal to DataFlow and requires no wire representation.
 *
 * When coercion is enabled (default), incoming string values are cast
 * to the declared type. On coercion failure the record is routed
 * according to the pipeline ErrorPolicy (ADR-006).
 *
 * Preconditions: none.
 *
 * Thread-safety: pure enum; immutable.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): enum cases are
 * structurally immutable; matching is exhaustive via match expressions.
 * Coercion is chosen per declared type when the schema validates a record.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Schema\PipelineSchema;
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 *
 * $schema = PipelineSchema::define()->column('price', SchemaType::Float);
 *
 * $result = $schema->apply(new ImmutableRecord(0, ['price' => '9.90']));
 *
 * assert($result->record->payload() === ['price' => 9.9]);
 * assert(SchemaType::Float->label() === 'float');
 * ```
 *
 * References: SPEC-001 §8 (schema); ADR-006.
 *
 * @since 4.1.0
 *
 * @api
 */
enum SchemaType
{
    /**
     * Native int. Coerces trimmed decimal strings with optional sign and
     * leading zeros ('007' → 7) and integral floats; rejects overflow
     * beyond PHP_INT_MAX instead of saturating.
     */
    case Integer;

    /** Native float. Coerces ints and trimmed numeric strings ('1e3' → 1000.0). */
    case Float;

    /**
     * Native bool. Coerces case-insensitively: 1/'1'/'true'/'yes'/'on' → true;
     * 0/'0'/'false'/'no'/'off' → false. Anything else is a violation.
     */
    case Boolean;

    /**
     * Native string. Coerces int, float, bool ('true'/'false'), Stringable,
     * BackedEnum and DateTimeInterface (ATOM). Arrays and other objects are
     * violations.
     */
    case String;

    /**
     * DateTimeImmutable. Accepts DateTimeInterface, int (Unix epoch, UTC) and
     * strings in: Y-m-d\TH:i:sP (Z allowed), Y-m-d\TH:i:s.uP, Y-m-d\TH:i:s,
     * Y-m-d H:i:s, Y-m-d. Unspecified fields are zeroed and impossible dates
     * (2024-02-30) are violations. Offset-less strings use the default timezone.
     */
    case DateTime;

    /** Accepts any PHP type without coercion or type-checking. */
    case Any;

    /** Human-readable label used in SchemaViolation messages. */
    public function label(): string
    {
        return match ($this) {
            self::Integer  => 'integer',
            self::Float    => 'float',
            self::Boolean  => 'boolean',
            self::String   => 'string',
            self::DateTime => 'datetime',
            self::Any      => 'any',
        };
    }
}
