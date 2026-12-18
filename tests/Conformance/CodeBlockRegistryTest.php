<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Conformance;

use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DfCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-021).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function dfCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(DfCode::class);

        self::assertSame('DF', $table->prefix);
        self::assertSame([5100, 5199], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/dataflow |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/dataflow');
        self::assertMatchesRegularExpression('/\A\| 5100–5199 \| DF \| kariricode\/dataflow \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'pipeline configuration and lifecycle' => [5100, 5109],
            'stage failure that halts the run'     => [5110, 5110],
            'stage execution and configuration'    => [5111, 5119],
            'sources'                              => [5120, 5129],
            'sinks'                                => [5130, 5139],
        ];

        foreach (DfCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
