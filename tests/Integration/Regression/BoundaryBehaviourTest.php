<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\SaveMode;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaResult;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\SortStage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Edge behaviour documented in SPEC-001 §8, §9 and §12 and ADR-011.
 */
final class BoundaryBehaviourTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/df-boundary-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    // ── Schema defaults ──────────────────────────────────────────────────

    #[Test]
    public function unknownFieldsAreKeptAndNullsRejectedUnlessDeclaredNullable(): void
    {
        $kept = PipelineSchema::define()->column('a')->apply(new ImmutableRecord(0, ['a' => 1, 'b' => 2]));
        self::assertSame(['a' => 1, 'b' => 2], $kept->record->payload());

        self::assertFalse(PipelineSchema::define()->column('a')->apply(new ImmutableRecord(0, ['a' => null]))->isValid());
        self::assertFalse(PipelineSchema::define()->optional('o')->apply(new ImmutableRecord(0, ['o' => null]))->isValid());

        $nullable = PipelineSchema::define()->column('n', SchemaType::Any, nullable: true)->apply(new ImmutableRecord(0, ['n' => null]));
        self::assertTrue($nullable->isValid());
        self::assertSame(['n' => null], $nullable->record->payload());
    }

    /** @return iterable<string, array{SchemaType, mixed, bool}> */
    public static function strictCases(): iterable
    {
        yield 'float accepts int'     => [SchemaType::Float, 3, true];
        yield 'float accepts float'   => [SchemaType::Float, 1.5, true];
        yield 'float refuses string'  => [SchemaType::Float, '1.5', false];
        yield 'boolean accepts bool'  => [SchemaType::Boolean, true, true];
        yield 'boolean refuses text'  => [SchemaType::Boolean, 'true', false];
        yield 'string accepts string' => [SchemaType::String, 'x', true];
        yield 'string refuses int'    => [SchemaType::String, 1, false];
        yield 'datetime accepts dti'  => [SchemaType::DateTime, new \DateTimeImmutable(), true];
        yield 'datetime refuses text' => [SchemaType::DateTime, '2024-01-15', false];
    }

    #[DataProvider('strictCases')]
    #[Test]
    public function strictModeAcceptsOnlyNativeTypes(SchemaType $type, mixed $value, bool $valid): void
    {
        self::assertSame($valid, PipelineSchema::define()->column('v', $type)->strict()->apply(new ImmutableRecord(0, ['v' => $value]))->isValid());
    }

    // ── Coercion edges ───────────────────────────────────────────────────

    /** @return iterable<string, array{SchemaType, mixed, mixed}> */
    public static function coercions(): iterable
    {
        yield 'int: leading zeros, sign'   => [SchemaType::Integer, '-007', -7];
        yield 'int: explicit plus'         => [SchemaType::Integer, '+5', 5];
        yield 'int: negative zero'         => [SchemaType::Integer, '-0', 0];
        yield 'int: zero'                  => [SchemaType::Integer, '0', 0];
        yield 'int: padded'                => [SchemaType::Integer, ' 42 ', 42];
        yield 'int: integral float'        => [SchemaType::Integer, 3.0, 3];
        yield 'int: PHP_INT_MIN as float'  => [SchemaType::Integer, (float) \PHP_INT_MIN, \PHP_INT_MIN];
        yield 'float: from int'            => [SchemaType::Float, 3, 3.0];
        yield 'float: padded text'         => [SchemaType::Float, ' 2.5 ', 2.5];
        yield 'bool: int one'              => [SchemaType::Boolean, 1, true];
        yield 'bool: int zero'             => [SchemaType::Boolean, 0, false];
        yield 'bool: word, any case'       => [SchemaType::Boolean, 'YES', true];
        yield 'string: int'                => [SchemaType::String, 42, '42'];
        yield 'string: float'              => [SchemaType::String, 1.5, '1.5'];
        yield 'string: enum'               => [SchemaType::String, SchemaFixture::On, 'on'];
        yield 'string: datetime'           => [SchemaType::String, new \DateTimeImmutable('2024-01-15 10:00:00+00:00'), '2024-01-15T10:00:00+00:00'];
    }

    #[DataProvider('coercions')]
    #[Test]
    public function coercion(SchemaType $type, mixed $input, mixed $expected): void
    {
        $result = self::coerce($type, $input);

        self::assertTrue($result->isValid(), $result->reason());
        self::assertSame($expected, $result->record->payload()['v']);
    }

    /** @return iterable<string, array{SchemaType, mixed}> */
    public static function violations(): iterable
    {
        yield 'int: trailing text'        => [SchemaType::Integer, '12abc'];
        yield 'int: fractional float'     => [SchemaType::Integer, 3.5];
        yield 'int: PHP_INT_MAX as float' => [SchemaType::Integer, (float) \PHP_INT_MAX];
        yield 'float: bool'               => [SchemaType::Float, true];
        yield 'float: word'               => [SchemaType::Float, 'abc'];
        yield 'bool: int two'             => [SchemaType::Boolean, 2];
        yield 'string: array'             => [SchemaType::String, ['a']];
    }

    #[DataProvider('violations')]
    #[Test]
    public function violation(SchemaType $type, mixed $input): void
    {
        self::assertFalse(self::coerce($type, $input)->isValid());
    }

    #[Test]
    public function stringableAndPaddedDatesCoerce(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'text';
            }
        };

        self::assertSame('text', self::coerce(SchemaType::String, $stringable)->record->payload()['v']);

        $date = self::coerce(SchemaType::DateTime, ' 2024-01-15 ')->record->payload()['v'];
        self::assertInstanceOf(\DateTimeImmutable::class, $date);
        self::assertSame('2024-01-15 00:00:00', $date->format('Y-m-d H:i:s'));
    }

    // ── JsonSink ─────────────────────────────────────────────────────────

    #[Test]
    public function jsonSinkWritesExactJsonLinesAndCountsAcrossFlushes(): void
    {
        $path = $this->dir . '/out.jsonl';
        $sink = new JsonSink($path);
        $sink->open();
        $sink->flush(); // nothing buffered: nothing written
        $sink->write(new ImmutableRecord(0, ['a' => 'ç/é']));
        $sink->flush();
        $sink->write(new ImmutableRecord(1, ['b' => 2]));
        $sink->close();

        self::assertSame("{\"a\":\"ç/é\"}\n{\"b\":2}\n", file_get_contents($path));
        self::assertSame(2, $sink->writtenCount());

        $sink->open(); // Overwrite: the count restarts with the file
        $sink->write(new ImmutableRecord(0, ['c' => 3]));
        $sink->close();
        self::assertSame([1, "{\"c\":3}\n"], [$sink->writtenCount(), file_get_contents($path)]);
    }

    #[Test]
    public function jsonSinkSaveModesAgainstExistingAndEmptyFiles(): void
    {
        $expect = [
            'Overwrite'      => "{\"n\":2}\n",
            'Append'         => "{\"n\":1}\n{\"n\":2}\n",
            'IgnoreIfExists' => "{\"n\":1}\n",
        ];

        foreach ($expect as $mode => $content) {
            $path = "{$this->dir}/{$mode}.jsonl";
            file_put_contents($path, "{\"n\":1}\n");
            $sink = new JsonSink($path, saveMode: constant(SaveMode::class . '::' . $mode));
            $sink->open();
            $sink->write(new ImmutableRecord(0, ['n' => 2]));
            $sink->close();
            self::assertSame($content, file_get_contents($path), $mode);
        }

        $empty = "{$this->dir}/empty.jsonl";
        touch($empty);
        $sink = new JsonSink($empty, saveMode: SaveMode::ErrorIfExists);
        $sink->open(); // an empty file does not count as existing
        $sink->close();

        file_put_contents($empty, "{}\n");
        $this->expectException(SinkException::class);
        (new JsonSink($empty, saveMode: SaveMode::ErrorIfExists))->open();
    }

    #[Test]
    public function jsonSinkRefusesValuesJsonCannotEncode(): void
    {
        $sink = new JsonSink($this->dir . '/bad.jsonl');
        $sink->open();

        try {
            $sink->write(new ImmutableRecord(0, ['v' => "\xB1\x31"]));
            $sink->close();
            self::fail('invalid UTF-8 must be refused');
        } catch (SinkException) {
            $this->addToAssertionCount(1);
        }
    }

    // ── SortStage ────────────────────────────────────────────────────────

    #[Test]
    public function sortOrderMatchesTheSpecification(): void
    {
        self::assertSame([1, 3, null], self::sorted([3, null, 1], new SortStage('n')), 'ascending by default, nulls last');
        self::assertSame([3, 1, null], self::sorted([3, null, 1], new SortStage('n', false)), 'nulls last when descending too');
        self::assertSame([1.5, 2, '10', 'x', true], self::sorted(['x', true, 2, '10', 1.5], new SortStage('n')), 'numbers, then strings, then other values');
        self::assertSame(['C', 'a', 'b'], self::sorted(['b', 'a', 'C'], new SortStage('n')), 'strings compare byte-wise');
    }

    // ── Checkpoint ───────────────────────────────────────────────────────

    #[Test]
    public function checkpointFileIsSanitisedNamedAndZeroIsAValidIndex(): void
    {
        $checkpoint = new Checkpoint('my pipe/x', $this->dir . '/');
        $checkpoint->save(0);

        $file = $this->dir . '/my_pipe_x.checkpoint.json';
        self::assertFileExists($file);
        self::assertTrue($checkpoint->hasCheckpoint(), 'index 0 is a real position');
        self::assertSame(0, (new Checkpoint('my pipe/x', $this->dir))->resumeFrom());

        $stored = json_decode((string) file_get_contents($file), true);
        self::assertIsArray($stored);
        self::assertSame(['index' => 0, 'pipeline' => 'my pipe/x'], array_intersect_key($stored, ['index' => 0, 'pipeline' => 0]));
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private static function coerce(SchemaType $type, mixed $value): SchemaResult
    {
        return PipelineSchema::define()->column('v', $type)->apply(new ImmutableRecord(0, ['v' => $value]));
    }

    /**
     * @param  list<mixed> $values
     * @return list<mixed>
     */
    private static function sorted(array $values, SortStage $stage): array
    {
        $sink = new ArraySink();
        DataFlow::pipeline()->from(new ArraySource(array_map(static fn(mixed $v): array => ['n' => $v], $values)))->pipe($stage)->into($sink)->run();

        return array_map(static fn(array $p): mixed => $p['n'], $sink->payloads());
    }
}

enum SchemaFixture: string
{
    case On = 'on';
}
