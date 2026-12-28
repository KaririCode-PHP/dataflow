<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Schema;

/**
 * Whether a schema column must be present, and the default used when it is not.
 *
 * A required column has no default by construction, so "required with a
 * default" cannot be expressed (Spec V4.3 §6, illegal states unrepresentable).
 *
 * Preconditions: none; defaults are type-checked when the column is
 * declared (DF_5104).
 *
 * Thread-safety: immutable.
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
 * use KaririCode\DataFlow\Core\Schema\Presence;
 * use KaririCode\DataFlow\Core\Schema\SchemaColumn;
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 *
 * $column = new SchemaColumn('locale', SchemaType::String, presence: Presence::optional('pt-BR'));
 * $schema = PipelineSchema::define()->add($column);
 *
 * $result = $schema->apply(new ImmutableRecord(0, []));
 *
 * assert($result->record->payload() === ['locale' => 'pt-BR']);
 * ```
 *
 * References: SPEC-001 §8 (schema).
 *
 * @since 5.0.0
 *
 * @api
 */
final readonly class Presence
{
    private function __construct(
        public bool $required,
        public mixed $default,
    ) {}

    public static function required(): self
    {
        return new self(true, null);
    }

    public static function optional(mixed $default = null): self
    {
        return new self(false, $default);
    }
}
