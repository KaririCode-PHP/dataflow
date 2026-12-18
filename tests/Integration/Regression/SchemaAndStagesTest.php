<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Core\Aggregation\Collect;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\Max;
use KaririCode\DataFlow\Core\Aggregation\Min;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaResult;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\RenameStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use KaririCode\DataFlow\Core\Stage\SortStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for schema, stage and aggregation defects (4.2.0).
 */
#[CoversClass(PipelineSchema::class)]
#[CoversClass(SchemaResult::class)]
#[CoversClass(GroupByStage::class)]
#[CoversClass(DeduplicateStage::class)]
final class SchemaAndStagesTest extends TestCase
{
    private function coerce(SchemaType $type, mixed $value): SchemaResult
    {
        return PipelineSchema::define()->column('v', $type)->apply(new ImmutableRecord(0, ['v' => $value]));
    }

    // ── Schema coercion ──────────────────────────────────────────────────

    #[Test]
    public function dateOnlyValuesAreMidnightNotCurrentTime(): void
    {
        $value = $this->coerce(SchemaType::DateTime, '2024-01-15')->record->payload()['v'];

        self::assertSame('2024-01-15 00:00:00', $value->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function impossibleCalendarDateIsAViolation(): void
    {
        self::assertFalse($this->coerce(SchemaType::DateTime, '2024-02-30')->isValid());
    }

    #[Test]
    public function isoTimestampsWithZuluAndFractionsAreAccepted(): void
    {
        self::assertTrue($this->coerce(SchemaType::DateTime, '2024-01-15T10:00:00Z')->isValid());
        self::assertSame('123000', $this->coerce(SchemaType::DateTime, '2024-01-15T10:00:00.123Z')->record->payload()['v']->format('u'));
    }

    /** @return iterable<string, array{mixed, int|null}> */
    public static function integerCases(): iterable
    {
        yield 'double sign'     => ['--5', null];
        yield 'overflow'        => ['99999999999999999999', null];
        yield 'leading zeros'   => ['007', 7];
        yield 'padded'          => [' 42 ', 42];
        yield 'explicit plus'   => ['+5', 5];
        yield 'negative zero'   => ['-0', 0];
        yield 'integral float'  => [5.0, 5];
        yield 'fractional'      => [5.5, null];
        yield 'bool rejected'   => [true, null];
    }

    #[DataProvider('integerCases')]
    #[Test]
    public function integerCoercionIsExactOrAViolation(mixed $input, ?int $expected): void
    {
        $result = $this->coerce(SchemaType::Integer, $input);

        self::assertSame($expected !== null, $result->isValid());
        if ($expected !== null) {
            self::assertSame($expected, $result->record->payload()['v']);
        }
    }

    #[Test]
    public function booleanCoercionIsCaseInsensitive(): void
    {
        self::assertTrue($this->coerce(SchemaType::Boolean, 'TRUE')->record->payload()['v']);
        self::assertTrue($this->coerce(SchemaType::Boolean, ' Yes ')->record->payload()['v']);
        self::assertFalse($this->coerce(SchemaType::Boolean, 'Off')->record->payload()['v']);
        self::assertFalse($this->coerce(SchemaType::Boolean, 'maybe')->isValid());
    }

    #[Test]
    public function stringCoercionNeverThrowsOnStructuredValues(): void
    {
        self::assertFalse($this->coerce(SchemaType::String, ['a' => 1])->isValid());
        self::assertFalse($this->coerce(SchemaType::String, new \stdClass())->isValid());
        self::assertSame('true', $this->coerce(SchemaType::String, true)->record->payload()['v']);
    }

    #[Test]
    public function nonArrayPayloadIsAViolationInsteadOfBeingDiscarded(): void
    {
        $result = PipelineSchema::define()->optional('v')->apply(new ImmutableRecord(0, 'scalar'));

        self::assertFalse($result->isValid());
        self::assertSame('scalar', $result->record->payload());
        self::assertStringContainsString('payload must be an array', $result->reason());
    }

    #[Test]
    public function invalidDefaultIsRejectedAtDefinitionTime(): void
    {
        $this->expectException(PipelineException::class);
        $this->expectExceptionCode(DfCode::PipelineMisconfigured->value);

        PipelineSchema::define()->optional('qty', SchemaType::Integer, default: 'many');
    }

    #[Test]
    public function strictAndStripBuildersCompile(): void
    {
        $schema = PipelineSchema::define()->column('id', SchemaType::Integer)->strict()->stripUnknownFields();

        self::assertFalse($schema->apply(new ImmutableRecord(0, ['id' => '1']))->isValid());
        self::assertSame(['id' => 1], $schema->apply(new ImmutableRecord(0, ['id' => 1, 'x' => 2]))->record->payload());
    }

    // ── Stages ───────────────────────────────────────────────────────────

    #[Test]
    public function selectFollowsDeclaredOrder(): void
    {
        $out = SelectStage::fields('name', 'id')->process(new ImmutableRecord(0, ['id' => 1, 'x' => 0, 'name' => 'a']));

        self::assertSame(['name' => 'a', 'id' => 1], $out->record->payload());
    }

    #[Test]
    public function renameCollisionIsAnErrorNotAnOrderDependentOverwrite(): void
    {
        $this->expectException(StageException::class);
        RenameStage::map(['a' => 'b'])->process(new ImmutableRecord(3, ['b' => 'original', 'a' => 'renamed']));
    }

    #[Test]
    public function sortComparatorIsSymmetricForMixedTypes(): void
    {
        $sort = SortStage::by('v');
        foreach ([['v' => '10'], ['v' => 9], ['v' => null], ['v' => '2']] as $i => $p) {
            $sort->process(new ImmutableRecord($i, $p));
        }

        self::assertSame(['2', 9, '10', null], array_map(static fn($r) => $r->payload()['v'], $sort->finalize()));

        $desc = SortStage::byDesc('v');
        foreach ([['v' => '10'], ['v' => null], ['v' => 'b'], ['v' => 9], ['v' => 'a']] as $i => $p) {
            $desc->process(new ImmutableRecord($i, $p));
        }

        self::assertSame(['b', 'a', '10', 9, null], array_map(static fn($r) => $r->payload()['v'], $desc->finalize()));
    }

    #[Test]
    public function deduplicationIsTypeAwareAndResettable(): void
    {
        $stage = DeduplicateStage::byField('k');
        $outcomes = static fn(array $values) => array_map(
            static fn($v) => $stage->process(new ImmutableRecord(0, ['k' => $v]))->outcome,
            $values,
        );

        self::assertSame(
            [StageOutcome::Continue, StageOutcome::Continue, StageOutcome::Continue, StageOutcome::Continue, StageOutcome::Skip],
            $outcomes([1, '1', null, '', 1]),
        );

        $stage->reset();
        self::assertSame(StageOutcome::Continue, $stage->process(new ImmutableRecord(0, ['k' => 1]))->outcome);
    }

    #[Test]
    public function validateStageAcceptsEmptyErrorArrayAsValid(): void
    {
        $stage = new ValidateStage(static fn(array $p): array => $p['ok'] ? [] : ['email' => ['required']]);

        self::assertSame(StageOutcome::Continue, $stage->process(new ImmutableRecord(0, ['ok' => true]))->outcome);
        self::assertSame('email: required', $stage->process(new ImmutableRecord(0, ['ok' => false]))->reason);
    }

    // ── GroupBy and aggregations ─────────────────────────────────────────

    #[Test]
    public function groupByStreamsWithOneAccumulatorSetPerGroup(): void
    {
        $sum   = Sum::ofAs('v', 'total');
        $stage = GroupByStage::byWith(['k'], [$sum, new Count('n')]);

        foreach (range(1, 1_000) as $i) {
            $stage->process(new ImmutableRecord($i, ['k' => $i % 3, 'v' => 1]));
        }

        self::assertSame(3, $stage->bufferSize());
        self::assertSame(
            [['k' => 1, 'total' => 334, 'n' => 334], ['k' => 2, 'total' => 333, 'n' => 333], ['k' => 0, 'total' => 333, 'n' => 333]],
            array_map(static fn($r) => $r->payload(), $stage->finalize()),
        );
        self::assertSame(0, $sum->result(), 'the prototype handed in is never mutated');
    }

    #[Test]
    public function groupByRejectsCollidingOutputFields(): void
    {
        $this->expectException(StageException::class);
        GroupByStage::byWith(['count'], [new Count('count')]);
    }

    #[Test]
    public function minMaxIgnoreNullsLikeSql(): void
    {
        $min = Min::of('v');
        $max = Max::of('v');
        foreach ([5, null, 7, null, 3] as $v) {
            $min->accumulate($v);
            $max->accumulate($v);
        }

        self::assertSame(3, $min->result());
        self::assertSame(7, $max->result());
    }

    #[Test]
    public function collectSkipsNullsAndUniqueIsTypeAware(): void
    {
        $collect = Collect::uniqueOf('v');
        foreach ([1, '1', null, 1, ['a'], ['a']] as $v) {
            $collect->accumulate($v);
        }

        self::assertSame([1, '1', ['a']], $collect->result());
    }
}
