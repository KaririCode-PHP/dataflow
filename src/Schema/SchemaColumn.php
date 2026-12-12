<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Schema;

/**
 * Immutable specification of a single column in a PipelineSchema.
 *
 * Preconditions: an optional column's default must convert to the column
 * type; PipelineSchema checks it when the column is added (DF_5104).
 *
 * Thread-safety: immutable; safe to share between runs and workers.
 *
 * Side effects: none.
 *
 * ARFA 1.3 P1 (Immutable State Transformation).
 *
 * Example:
 *
 *    SchemaColumn::integer('age')
 *   SchemaColumn::nullable('bio')
 *   SchemaColumn::optional('locale', SchemaType::String, default: 'pt-BR')
 *
 * @since 4.1.0
 *
 * @api
 */
final readonly class SchemaColumn
{
    public bool $required;
    public mixed $default;

    public function __construct(
        public string $name,
        public SchemaType $type = SchemaType::Any,
        public bool $nullable = false,
        ?Presence $presence = null,
    ) {
        $presence ??= Presence::required();
        $this->required = $presence->required;
        $this->default  = $presence->default;
    }

    public static function integer(string $name, bool $required = true): self
    {
        return new self($name, SchemaType::Integer, presence: $required ? null : Presence::optional());
    }

    public static function float(string $name, bool $required = true): self
    {
        return new self($name, SchemaType::Float, presence: $required ? null : Presence::optional());
    }

    public static function boolean(string $name, bool $required = true): self
    {
        return new self($name, SchemaType::Boolean, presence: $required ? null : Presence::optional());
    }

    public static function string(string $name, bool $required = true): self
    {
        return new self($name, SchemaType::String, presence: $required ? null : Presence::optional());
    }

    public static function dateTime(string $name, bool $required = true): self
    {
        return new self($name, SchemaType::DateTime, presence: $required ? null : Presence::optional());
    }

    public static function nullable(string $name, SchemaType $type = SchemaType::Any): self
    {
        return new self($name, $type, nullable: true, presence: Presence::optional());
    }

    public static function optional(string $name, SchemaType $type = SchemaType::Any, mixed $default = null): self
    {
        return new self($name, $type, presence: Presence::optional($default));
    }
}
