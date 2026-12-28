<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Stage;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\EnrichStage;
use KaririCode\DataFlow\Core\Stage\RenameStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\StageFailedException;
use KaririCode\DataFlow\Exception\StageConfigurationException;
use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ValidateStage::class)]
#[CoversClass(EnrichStage::class)]
#[CoversClass(RenameStage::class)]
#[CoversClass(DropStage::class)]
#[CoversClass(DeduplicateStage::class)]
final class StageContractTest extends TestCase
{
    /** @return iterable<string, array{bool|string|array<array-key, mixed>, StageOutcome, ?string}> */
    public static function validationVerdicts(): iterable
    {
        yield 'true' => [true, StageOutcome::Continue, null];
        yield 'empty violations' => [[], StageOutcome::Continue, null];
        yield 'false' => [false, StageOutcome::DeadLetter, 'validation failed'];
        yield 'empty string' => ['', StageOutcome::DeadLetter, 'validation failed'];
        yield 'message' => ['missing name', StageOutcome::DeadLetter, 'missing name'];
        yield 'field messages' => [['name' => ['required', 'invalid'], 'count' => 12, 'detail' => null, 0 => 'check'], StageOutcome::DeadLetter, 'name: required, invalid; count: 12; detail: null; check'];
        yield 'nested diagnostics' => [['field' => [null, 'required']], StageOutcome::DeadLetter, 'field: null, required'];
    }

    #[Test]
    #[DataProvider('validationVerdicts')]
    public function validationPreservesTheDeclaredVerdict(bool|string|array $verdict, StageOutcome $outcome, ?string $reason): void
    {
        $stage = new ValidateStage(static fn(mixed $payload): bool|string|array => $verdict);
        $record = new ImmutableRecord(5, ['name' => 'sample']);
        $result = $stage->process($record);
        self::assertSame('validate', $stage->name());
        self::assertSame($outcome, $result->outcome);
        self::assertSame($reason, $result->reason);
        self::assertSame($record->payload(), $result->record->payload());
    }

    #[Test]
    public function validationSkipAndFailAreDistinctPolicies(): void
    {
        $record = new ImmutableRecord(2, []);
        $skip = new ValidateStage(static fn(mixed $payload): bool => false, ErrorPolicy::Skip);
        self::assertSame(StageOutcome::Skip, $skip->process($record)->outcome);
        $fail = new ValidateStage(static fn(mixed $payload): bool => false, ErrorPolicy::Fail);
        $this->expectException(StageFailedException::class);
        $fail->process($record);
    }

    #[Test]
    public function invalidValidatorResultIsAConfigurationFailure(): void
    {
        $validator = static fn(mixed $payload): mixed => 37;
        $stage = new ValidateStage($validator);
        $this->expectException(StageConfigurationException::class);
        $stage->process(new ImmutableRecord(0, []));
    }

    #[Test]
    public function enrichmentMergesOrReplacesWithoutChangingOriginalRecord(): void
    {
        $original = new ImmutableRecord(7, ['id' => 1, 'label' => 'old']);
        $merge = new EnrichStage(static fn(mixed $payload): array => ['label' => 'new']);
        self::assertSame('enrich', $merge->name());
        self::assertSame(['id' => 1, 'label' => 'new'], $merge->process($original)->record->payload());
        $replace = new EnrichStage(static fn(mixed $payload): array => ['label' => 'new'], mergeArrays: false);
        self::assertSame(['label' => 'new'], $replace->process($original)->record->payload());
        self::assertSame(['label' => 'new'], $merge->process(new ImmutableRecord(0, 'raw'))->record->payload());
        $scalar = new EnrichStage(static fn(mixed $payload): string => 'new');
        self::assertSame('new', $scalar->process($original)->record->payload());
        self::assertSame(['id' => 1, 'label' => 'old'], $original->payload());
    }

    #[Test]
    public function enrichmentReportsCallbackFailure(): void
    {
        $stage = new EnrichStage(static fn(mixed $payload): never => throw new \RuntimeException('Unavailable'));
        $this->expectException(StageProcessingFailedException::class);
        $stage->process(new ImmutableRecord(2, []));
    }

    #[Test]
    public function fieldStagesPreserveScalarAndNumericFields(): void
    {
        $drop = DropStage::fields('name');
        $rename = RenameStage::map(['name' => 'label']);
        $record = new ImmutableRecord(0, 'raw');
        self::assertSame('drop', $drop->name());
        self::assertSame('rename', $rename->name());
        self::assertSame($record, $drop->process($record)->record);
        self::assertSame($record, $rename->process($record)->record);
        self::assertSame([0 => 'numeric', 'label' => 'value'], $rename->process(new ImmutableRecord(0, [0 => 'numeric', 'name' => 'value']))->record->payload());
        $this->expectException(InvalidRecordException::class);
        $rename->process(new ImmutableRecord(0, ['name' => 'value', 'label' => 'existing']));
    }

    #[Test]
    public function deduplicationResetsStateBetweenRuns(): void
    {
        $stage = new DeduplicateStage(static fn(mixed $value): string => serialize($value), capacity: 1);
        $a = new ImmutableRecord(0, ['id' => 1]);
        $b = new ImmutableRecord(1, ['id' => 2]);
        self::assertSame('deduplicate', $stage->name());
        self::assertFalse($stage->isSaturated());
        self::assertSame(StageOutcome::Continue, $stage->process($a)->outcome);
        self::assertSame(1, $stage->seenCount());
        self::assertTrue($stage->isSaturated());
        self::assertSame(StageOutcome::Skip, $stage->process($a)->outcome);
        self::assertSame(StageOutcome::Continue, $stage->process($b)->outcome);
        self::assertSame(1, $stage->seenCount());
        $stage->reset();
        self::assertFalse($stage->isSaturated());
        self::assertSame(0, $stage->seenCount());
        self::assertSame(StageOutcome::Continue, $stage->process($a)->outcome);
    }
}
