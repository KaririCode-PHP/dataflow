<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Schema;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaColumn;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Schema\SchemaViolation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PipelineSchemaTest extends TestCase
{
    private function record(array $payload): ImmutableRecord
    {
        return new ImmutableRecord(0, $payload);
    }

    // ── SchemaViolation ──────────────────────────────────────────────────

    #[Test]
    public function violationMissing(): void
    {
        $v = SchemaViolation::missing('name');
        $this->assertSame('name', $v->field);
        $this->assertStringContainsString('absent', $v->reason);
    }

    #[Test]
    public function violationTypeMismatch(): void
    {
        $v = SchemaViolation::typeMismatch('age', SchemaType::Integer, 'thirty');
        $this->assertSame('age', $v->field);
        $this->assertStringContainsString('integer', $v->reason);
    }

    #[Test]
    public function violationToString(): void
    {
        $v = SchemaViolation::missing('email');
        $this->assertStringStartsWith('schema:email', $v->toString());
    }

    // ── SchemaColumn factories ───────────────────────────────────────────

    #[Test]
    public function schemaColumnFactories(): void
    {
        $this->assertSame(SchemaType::Integer, SchemaColumn::integer('age')->type);
        $this->assertSame(SchemaType::Float, SchemaColumn::float('price')->type);
        $this->assertSame(SchemaType::Boolean, SchemaColumn::boolean('active')->type);
        $this->assertSame(SchemaType::String, SchemaColumn::string('name')->type);
        $this->assertSame(SchemaType::DateTime, SchemaColumn::dateTime('created_at')->type);
        $this->assertTrue(SchemaColumn::nullable('x')->nullable);
        $this->assertFalse(SchemaColumn::optional('x', default: 42)->required);
    }

    // ── PipelineSchema — pass-through ────────────────────────────────────

    #[Test]
    public function noSchemaPassesThrough(): void
    {
        $schema = PipelineSchema::define()
            ->column('name', SchemaType::String)
            ->column('age', SchemaType::Integer);

        $record = $this->record(['name' => 'Alice', 'age' => 30]);
        $result = $schema->apply($record);
        $out    = $result->record;
        $v      = $result->violations;

        $this->assertSame([], $v);
        $this->assertSame(['name' => 'Alice', 'age' => 30], $out->payload());
    }

    // ── Coercion ─────────────────────────────────────────────────────────

    #[Test]
    public function stringToIntegerCoercion(): void
    {
        $schema = PipelineSchema::define()->column('qty', SchemaType::Integer);
        $result = $schema->apply($this->record(['qty' => '42']));
        $out    = $result->record;
        $v      = $result->violations;

        $this->assertSame([], $v);
        $this->assertSame(42, $out->payload()['qty']);
    }

    #[Test]
    public function stringToFloatCoercion(): void
    {
        $schema = PipelineSchema::define()->column('price', SchemaType::Float);
        $result = $schema->apply($this->record(['price' => '9.99']));
        $out    = $result->record;
        $v      = $result->violations;

        $this->assertSame([], $v);
        $this->assertEqualsWithDelta(9.99, $out->payload()['price'], 0.001);
    }

    #[Test]
    public function stringToBooleanCoercion(): void
    {
        $schema = PipelineSchema::define()->column('active', SchemaType::Boolean);

        $out = $schema->apply($this->record(['active' => 'true']))->record;
        $this->assertTrue($out->payload()['active']);

        $out = $schema->apply($this->record(['active' => '0']))->record;
        $this->assertFalse($out->payload()['active']);
    }

    #[Test]
    public function dateTimeCoercion(): void
    {
        $schema = PipelineSchema::define()->column('created_at', SchemaType::DateTime);
        $result = $schema->apply(
            $this->record(['created_at' => '2025-03-01']),
        );
        $out    = $result->record;
        $v      = $result->violations;

        $this->assertSame([], $v);
        $this->assertInstanceOf(\DateTimeImmutable::class, $out->payload()['created_at']);
    }

    // ── Violations ───────────────────────────────────────────────────────

    #[Test]
    public function missingRequiredFieldProducesViolation(): void
    {
        $schema = PipelineSchema::define()->column('email', SchemaType::String);
        $v = $schema->apply($this->record(['name' => 'Alice']))->violations;

        $this->assertCount(1, $v);
        $this->assertSame('email', $v[0]->field);
    }

    #[Test]
    public function nullOnNonNullableProducesViolation(): void
    {
        $schema = PipelineSchema::define()->column('name', SchemaType::String, nullable: false);
        $v = $schema->apply($this->record(['name' => null]))->violations;

        $this->assertCount(1, $v);
    }

    #[Test]
    public function badCoercionProducesViolation(): void
    {
        $schema = PipelineSchema::define()->column('age', SchemaType::Integer);
        $v = $schema->apply($this->record(['age' => 'not-a-number']))->violations;

        $this->assertCount(1, $v);
        $this->assertSame('age', $v[0]->field);
    }

    #[Test]
    public function strictModeTypeCheckFails(): void
    {
        $schema = PipelineSchema::define()->strict()->column('age', SchemaType::Integer);
        $v = $schema->apply($this->record(['age' => '42']))->violations;

        $this->assertCount(1, $v);
    }

    public static function conversionBoundaries(): iterable
    {
        yield 'float native integer' => [SchemaType::Float, 42, 42.0];
        yield 'boolean native false' => [SchemaType::Boolean, false, false];
        yield 'boolean integer zero' => [SchemaType::Boolean, 0, false];
        yield 'date native immutable' => [SchemaType::DateTime, new \DateTimeImmutable('@0'), new \DateTimeImmutable('@0')];
        yield 'date mutable' => [SchemaType::DateTime, new \DateTime('@0'), new \DateTimeImmutable('@0')];
        yield 'date integer timestamp' => [SchemaType::DateTime, 0, new \DateTimeImmutable('@0')];
        yield 'string date' => [SchemaType::String, new \DateTimeImmutable('@0'), '1970-01-01T00:00:00+00:00'];
        yield 'string false' => [SchemaType::String, false, 'false'];
    }

    #[DataProvider('conversionBoundaries')]
    #[Test]
    public function conversionPreservesDocumentedValueTypes(SchemaType $type, mixed $input, mixed $expected): void
    {
        $result = PipelineSchema::define()->column('value', $type)->apply($this->record(['value' => $input]));
        self::assertTrue($result->isValid());
        if ($expected instanceof \DateTimeImmutable) {
            self::assertInstanceOf(\DateTimeImmutable::class, $result->record->payload()['value']);
            self::assertEquals($expected, $result->record->payload()['value']);
        } else {
            self::assertSame($expected, $result->record->payload()['value']);
        }
    }

    // ── Default and optional ─────────────────────────────────────────────

    #[Test]
    public function optionalWithDefaultApplied(): void
    {
        $schema = PipelineSchema::define()
            ->add(SchemaColumn::optional('locale', SchemaType::String, default: 'pt-BR'));

        $result = $schema->apply($this->record(['name' => 'Alice']));
        $out    = $result->record;
        $v      = $result->violations;
        $this->assertSame([], $v);
        $this->assertSame('pt-BR', $out->payload()['locale']);
    }

    #[Test]
    public function incompatibleDefaultAfterEnablingStrictModeRejectsMissingField(): void
    {
        $coercing = PipelineSchema::define()->optional('quantity', SchemaType::Integer, default: '42');
        $input = $this->record(['name' => 'Alice']);
        $strict = $coercing->strict();
        $result = $strict->apply($input);

        self::assertFalse($result->isValid());
        self::assertSame($input, $result->record);
        self::assertCount(1, $result->violations);
        self::assertSame('quantity', $result->violations[0]->field);
        self::assertSame(42, $coercing->apply($input)->record->payload()['quantity']);
        self::assertTrue($strict->apply($this->record(['quantity' => 7]))->isValid());
    }

    #[Test]
    public function compatibleDefaultAfterEnablingStrictModeRemainsValid(): void
    {
        $result = PipelineSchema::define()->optional('quantity', SchemaType::Integer, default: 42)
            ->strict()->apply($this->record([]));

        self::assertTrue($result->isValid());
        self::assertSame(['quantity' => 42], $result->record->payload());
    }

    // ── stripUnknownFields ───────────────────────────────────────────────

    #[Test]
    public function stripUnknownFields(): void
    {
        $schema = PipelineSchema::define()
            ->stripUnknownFields()
            ->column('name', SchemaType::String);

        $out = $schema->apply($this->record(['name' => 'Alice', 'extra' => 'x']))->record;
        $this->assertArrayNotHasKey('extra', $out->payload());
        $this->assertArrayHasKey('name', $out->payload());
    }
}
