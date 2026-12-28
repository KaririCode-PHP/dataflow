<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Schema;

use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Exception\PipelineConfigurationException;
use KaririCode\DataFlow\Exception\PipelineException;

/**
 * Declarative payload contract validated before the first stage.
 *
 * Coercion (default) converts string input — typical of CSV, XML and query
 * strings — into native types; strict() only type-checks. A record with any
 * violation is routed by the pipeline ErrorPolicy with every violation in
 * the reason, and its payload is left untouched.
 *
 * Preconditions: a default must convert to its column type when declared
 * (DF_5104).
 *
 * Thread-safety: immutable once built: every builder method returns a new
 * schema.
 *
 * Side effects: none; apply() returns a new result and never changes the
 * input record.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): every builder call returns
 * a new schema; apply() never mutates the input record.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\ImmutableRecord;
 * use KaririCode\DataFlow\Core\Schema\PipelineSchema;
 * use KaririCode\DataFlow\Core\Schema\SchemaType;
 *
 * $schema = PipelineSchema::define()
 *     ->column('id', SchemaType::Integer)
 *     ->optional('locale', SchemaType::String, default: 'pt-BR')
 *     ->stripUnknownFields();
 *
 * $result = $schema->apply(new ImmutableRecord(0, ['id' => '42', 'debug' => true]));
 *
 * assert($result->isValid());
 * assert($result->record->payload() === ['id' => 42, 'locale' => 'pt-BR']);
 * ```
 *
 * References: SPEC-001 §8 (schema); ADR-006.
 *
 * @since 4.1.0
 *
 * @api
 */
final readonly class PipelineSchema
{
    /** Parse formats tried in order; '!' zeroes every unspecified field. */
    private const array DATE_FORMATS = [
        '!Y-m-d\TH:i:sP',
        '!Y-m-d\TH:i:s.uP',
        '!Y-m-d\TH:i:s',
        '!Y-m-d H:i:s',
        '!Y-m-d',
    ];

    private const array TRUE_TOKENS  = ['1', 'true', 'yes', 'on'];
    private const array FALSE_TOKENS = ['0', 'false', 'no', 'off'];

    /** @param array<string, SchemaColumn> $columns */
    private function __construct(
        private array $columns,
        private bool  $coerce,
        private bool  $stripUnknown,
    ) {}

    // ── Builder ──────────────────────────────────────────────────────────

    public static function define(): self
    {
        return new self(columns: [], coerce: true, stripUnknown: false);
    }

    /** Declare a required column. */
    public function column(string $name, SchemaType $type = SchemaType::Any, bool $nullable = false): self
    {
        return $this->add(new SchemaColumn(name: $name, type: $type, nullable: $nullable));
    }

    /** Declare an optional column; $default (type-checked now) fills it when absent. */
    public function optional(string $name, SchemaType $type = SchemaType::Any, mixed $default = null, bool $nullable = false): self
    {
        return $this->add(new SchemaColumn(name: $name, type: $type, nullable: $nullable, presence: Presence::optional($default)));
    }

    /** @throws PipelineException DF_5104 when the default does not satisfy the column type */
    public function add(SchemaColumn $col): self
    {
        if ($col->default !== null && $this->convert(field: $col->name, type: $col->type, value: $col->default) instanceof SchemaViolation) {
            throw PipelineConfigurationException::invalidColumnDefault($col->name, $col->type->label());
        }

        $columns = $this->columns;
        $columns[$col->name] = $col;

        return new self(columns: $columns, coerce: $this->coerce, stripUnknown: $this->stripUnknown);
    }

    /** Disable string-to-type coercion; values must already have the declared type. */
    public function strict(): self
    {
        return new self(columns: $this->columns, coerce: false, stripUnknown: $this->stripUnknown);
    }

    /** Remove payload fields not declared in the schema. */
    public function stripUnknownFields(): self
    {
        return new self(columns: $this->columns, coerce: $this->coerce, stripUnknown: true);
    }

    // ── Validation & coercion ────────────────────────────────────────────

    public function apply(DataRecord $record): SchemaResult
    {
        $payload = $record->payload();

        if (!is_array($payload)) {
            return new SchemaResult($record, [SchemaViolation::notAnArray($payload)]);
        }

        $violations = [];
        $coerced    = $payload;

        foreach ($this->columns as $column) {
            $violation = $this->checkColumn(column: $column, payload: $payload, coerced: $coerced);

            if ($violation !== null) {
                $violations[] = $violation;
            }
        }

        if ($violations !== []) {
            return new SchemaResult($record, $violations);
        }

        if ($this->stripUnknown && $this->columns !== []) {
            $coerced = array_intersect_key($coerced, $this->columns);
        }

        return new SchemaResult($record->withPayload($coerced));
    }

    /**
     * Validate one column of $payload; a converted value is written to $coerced.
     *
     * @param array<array-key, mixed> $payload
     * @param array<array-key, mixed> $coerced
     */
    private function checkColumn(SchemaColumn $column, array $payload, array &$coerced): ?SchemaViolation
    {
        $name = $column->name;

        if (!array_key_exists($name, $payload)) {
            return $this->fillMissing($column, $coerced);
        }

        $value = $payload[$name];

        if ($value === null) {
            return $column->nullable ? null : SchemaViolation::nonNullable($name, $value);
        }

        $typed = $this->convert(field: $name, type: $column->type, value: $value);

        if ($typed instanceof SchemaViolation) {
            return $typed;
        }

        $coerced[$name] = $typed;

        return null;
    }

    /** @param array<array-key, mixed> $coerced */
    private function fillMissing(SchemaColumn $column, array &$coerced): ?SchemaViolation
    {
        if ($column->required) {
            return SchemaViolation::missing($column->name);
        }

        if ($column->default !== null) {
            $typed = $this->convert(field: $column->name, type: $column->type, value: $column->default);

            if ($typed instanceof SchemaViolation) {
                return $typed;
            }

            $coerced[$column->name] = $typed;
        }

        return null;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /** Returns the typed value, or a SchemaViolation (never a legal value). */
    private function convert(string $field, SchemaType $type, mixed $value): mixed
    {
        if ($type === SchemaType::Any) {
            return $value;
        }

        if (!$this->coerce) {
            $ok = match ($type) {
                SchemaType::Integer  => is_int($value),
                SchemaType::Float    => is_float($value) || is_int($value),
                SchemaType::Boolean  => is_bool($value),
                SchemaType::String   => is_string($value),
                SchemaType::DateTime => $value instanceof \DateTimeImmutable,
            };

            return $ok ? $value : SchemaViolation::typeMismatch(field: $field, expected: $type, actual: $value);
        }

        $converted = match ($type) {
            SchemaType::Integer  => $this->toInteger($value),
            SchemaType::Float    => $this->toFloat($value),
            SchemaType::Boolean  => $this->toBoolean($value),
            SchemaType::String   => $this->toText($value),
            SchemaType::DateTime => $this->toDateTime($value),
        };

        return $converted ?? SchemaViolation::coercionFailed(field: $field, target: $type, actual: $value);
    }

    private function toInteger(mixed $value): ?int
    {
        return match (true) {
            is_int($value)    => $value,
            is_float($value)  => self::floatToInteger($value),
            is_string($value) => self::stringToInteger($value),
            default           => null,
        };
    }

    /** Integral floats within the 64-bit range only (no silent truncation). */
    private static function floatToInteger(float $value): ?int
    {
        $limit = 2.0 ** 63.0;

        return is_finite($value) && floor($value) === $value && $value >= -$limit && $value < $limit
            ? (int) $value
            : null;
    }

    /** Optional sign, digits only; leading zeros allowed; overflow rejected. */
    private static function stringToInteger(string $value): ?int
    {
        if (preg_match('/^([+-]?)0*(\d+)$/', trim($value), $m) !== 1) {
            return null;
        }

        $normalized = ($m[1] === '-' && $m[2] !== '0' ? '-' : '') . $m[2];
        $int        = (int) $normalized;

        return (string) $int === $normalized ? $int : null;
    }

    private function toFloat(mixed $value): ?float
    {
        if (is_float($value) || is_int($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }

    private function toBoolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === 0) {
            return $value === 1;
        }

        if (!is_string($value)) {
            return null;
        }

        $token = strtolower(trim($value));

        return match (true) {
            in_array($token, self::TRUE_TOKENS, strict: true)  => true,
            in_array($token, self::FALSE_TOKENS, strict: true) => false,
            default                                            => null,
        };
    }

    private function toText(mixed $value): ?string
    {
        return match (true) {
            is_string($value)                   => $value,
            is_int($value), is_float($value)    => (string) $value,
            is_bool($value)                     => $value ? 'true' : 'false',
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::ATOM),
            $value instanceof \BackedEnum       => (string) $value->value,
            $value instanceof \Stringable       => (string) $value,
            default                             => null,
        };
    }

    private function toDateTime(mixed $value): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        if (is_int($value)) {
            return new \DateTimeImmutable('@' . $value);
        }

        if (!is_string($value)) {
            return null;
        }

        $text = trim($value);

        foreach (self::DATE_FORMATS as $format) {
            $parsed = \DateTimeImmutable::createFromFormat($format, $text);

            if ($parsed !== false && \DateTimeImmutable::getLastErrors() === false) {
                return $parsed;
            }
        }

        return null;
    }
}
