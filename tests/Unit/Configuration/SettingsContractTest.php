<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Configuration;

use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Configuration\ExecutionPolicy;
use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Configuration\Instrumentation;
use KaririCode\DataFlow\Configuration\RecoveryPolicy;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\PipelineMode;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Core\Schema\SchemaColumn;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ValueFormatter;
use KaririCode\DataFlow\ValueObject\RecordCounts;
use KaririCode\DataFlow\ValueObject\RunOutcome;
use KaririCode\DataFlow\ValueObject\TraceId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Documented defaults and boundary guards of the 5.0 configuration and value objects.
 */
final class SettingsContractTest extends TestCase
{
    // ── Documented defaults ──────────────────────────────────────────────

    #[Test]
    public function defaultsMatchTheDocumentation(): void
    {
        $execution = new ExecutionPolicy();
        self::assertSame([PipelineMode::Batch, 500, ErrorPolicy::DeadLetter, 1_000], [$execution->mode, $execution->batchSize, $execution->errorPolicy, $execution->flushIntervalMs]);

        $recovery = new RecoveryPolicy();
        self::assertSame([null, 10_000, null], [$recovery->retry, $recovery->deadLetterCapacity, $recovery->checkpoint]);

        $http = new HttpOptions();
        self::assertSame([30, [], []], [$http->timeoutSeconds, $http->headers, $http->allowedHosts]);
        self::assertFalse($http->restrictsHosts());

        $counts = new RecordCounts();
        self::assertSame([0, 0, 0, 0], [$counts->processed, $counts->written, $counts->skipped, $counts->deadLettered]);

        $outcome = new RunOutcome();
        self::assertSame([[], null, -1], [$outcome->deadLetterRecords, $outcome->stoppedReason, $outcome->resumedFromIndex]);

        $dialect = new CsvDialect();
        self::assertSame([',', '"', '', true], [$dialect->separator, $dialect->enclosure, $dialect->escape, $dialect->header]);
    }

    // ── Boundaries: the smallest legal value passes, the next one down fails ──

    /** @return iterable<string, array{\Closure(): mixed, bool}> */
    public static function boundaries(): iterable
    {
        yield 'batchSize 1'           => [static fn() => new ExecutionPolicy(batchSize: 1), true];
        yield 'batchSize 0'           => [static fn() => new ExecutionPolicy(batchSize: 0), false];
        yield 'flushInterval 1'       => [static fn() => new ExecutionPolicy(flushIntervalMs: 1), true];
        yield 'flushInterval 0'       => [static fn() => new ExecutionPolicy(flushIntervalMs: 0), false];
        yield 'capacity 0'            => [static fn() => new RecoveryPolicy(deadLetterCapacity: 0), true];
        yield 'capacity -1'           => [static fn() => new RecoveryPolicy(deadLetterCapacity: -1), false];
        yield 'timeout 1'             => [static fn() => new HttpOptions(timeoutSeconds: 1), true];
        yield 'timeout 0'             => [static fn() => new HttpOptions(timeoutSeconds: 0), false];
        yield 'maxPages 1'            => [static fn() => new HttpPagination(maxPages: 1), true];
        yield 'maxPages 0'            => [static fn() => new HttpPagination(maxPages: 0), false];
        yield 'page extractor only'   => [static fn() => HttpPagination::byPage(static fn(): ?int => null), true];
        yield 'cursor extractor only' => [static fn() => HttpPagination::byCursor(static fn(): ?string => null), true];
        yield 'both extractors'       => [static fn() => new HttpPagination(static fn(): ?int => null, static fn(): ?string => null), false];
        yield 'counts all zero'       => [static fn() => new RecordCounts(0, 0, 0, 0), true];
        yield 'negative count'        => [static fn() => new RecordCounts(0, 0, 0, -1), false];
        yield 'escape one byte'       => [static fn() => new CsvDialect(escape: '\\'), true];
        yield 'escape two bytes'      => [static fn() => new CsvDialect(escape: '\\\\'), false];
        yield 'separator two bytes'   => [static fn() => new CsvDialect(separator: ';;'), false];
        yield 'enclosure two bytes'   => [static fn() => new CsvDialect(enclosure: "''"), false];
        yield 'separator = enclosure' => [static fn() => new CsvDialect(separator: '"'), false];
        yield 'observer not a list'   => [static fn() => new Instrumentation(observers: ['x' => new \stdClass()]), false];
        yield 'observer wrong type'   => [static fn() => new Instrumentation(observers: [new \stdClass()]), false];
    }

    #[DataProvider('boundaries')]
    #[Test]
    public function boundary(\Closure $build, bool $accepted): void
    {
        try {
            $build();
            self::assertTrue($accepted, 'must be refused');
        } catch (DataFlowException) {
            self::assertFalse($accepted, 'must be accepted');
        }
    }

    // ── HttpOptions: header injection and host normalisation ─────────────

    #[Test]
    public function lineBreaksAreRefusedInHeaderNamesAndValues(): void
    {
        foreach ([["X-A\r\nX-B" => 'v'], ['X-A' => "v\nX-B: 1"]] as $headers) {
            try {
                new HttpOptions(headers: $headers);
                self::fail('a CR or LF must be refused in ' . json_encode($headers));
            } catch (DataFlowException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function allowedHostsAreLowercasedIntoAList(): void
    {
        $options = new HttpOptions(allowedHosts: ['a' => 'API.Example.com', 'b' => 'cdn.example.com']);

        self::assertSame(['api.example.com', 'cdn.example.com'], $options->allowedHosts);
        self::assertTrue($options->restrictsHosts());
        self::assertTrue($options->allows('api.EXAMPLE.com'));
        self::assertFalse($options->allows('evil.example.com'));
    }

    // ── TraceId format ───────────────────────────────────────────────────

    #[Test]
    public function traceIdRejectsAnythingBeyondExactly32LowercaseHex(): void
    {
        $valid = '4bf92f3577b34da6a3ce929d0e0e4736';
        self::assertSame($valid, TraceId::from($valid)->value);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', TraceId::generate()->value);

        foreach (['x' . $valid, $valid . 'x', strtoupper($valid), substr($valid, 1)] as $invalid) {
            try {
                TraceId::from($invalid);
                self::fail("'{$invalid}' must be refused");
            } catch (DataFlowException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ── Schema columns and types ─────────────────────────────────────────

    #[Test]
    public function typedColumnFactoriesAreRequiredUnlessToldOtherwise(): void
    {
        $factories = [
            'integer'  => SchemaType::Integer,
            'float'    => SchemaType::Float,
            'boolean'  => SchemaType::Boolean,
            'string'   => SchemaType::String,
            'dateTime' => SchemaType::DateTime,
        ];

        foreach ($factories as $factory => $type) {
            $required = SchemaColumn::$factory('f');
            $optional = SchemaColumn::$factory('f', false);

            self::assertSame([$type, true, false], [$required->type, $required->required, $required->nullable], $factory);
            self::assertSame([$type, false, null], [$optional->type, $optional->required, $optional->default], $factory);
        }

        self::assertSame(
            ['integer', 'float', 'boolean', 'string', 'datetime', 'any'],
            array_map(static fn(SchemaType $t): string => $t->label(), SchemaType::cases()),
        );
    }

    // ── ValueFormatter: one assertion per supported shape ────────────────

    #[Test]
    public function nestedValuesNormalizeWithoutLeakingNativeObjectRepresentation(): void
    {
        $input = ['timestamp' => new \DateTimeImmutable('2024-01-15T10:00:00+00:00'), 'nested' => [PureFixture::Pure, BackedFixture::B]];
        self::assertSame('{"timestamp":"2024-01-15T10:00:00+00:00","nested":["Pure","b"]}', ValueFormatter::toText($input));
    }

    #[Test]
    public function nonFiniteValueInsideArrayIsRejectedWithCause(): void
    {
        try {
            ValueFormatter::toText(['amount' => INF]);
            self::fail('Non-finite JSON values must be rejected.');
        } catch (SinkException $error) {
            self::assertInstanceOf(\JsonException::class, $error->getPrevious());
        }
    }

    #[Test]
    public function valueFormatterRendersEverySupportedShape(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'str';
            }
        };

        self::assertSame('', ValueFormatter::toText(null));
        self::assertSame(['true', 'false'], [ValueFormatter::toText(true), ValueFormatter::toText(false)]);
        self::assertSame(['42', '1.5'], [ValueFormatter::toText(42), ValueFormatter::toText(1.5)]);
        self::assertSame('2024-01-15T10:00:00+00:00', ValueFormatter::toText(new \DateTimeImmutable('2024-01-15 10:00:00+00:00')));
        self::assertSame(['b', 'Pure'], [ValueFormatter::toText(BackedFixture::B), ValueFormatter::toText(PureFixture::Pure)]);
        self::assertSame('str', ValueFormatter::toText($stringable));
        self::assertSame('{"a":[1,2]}', ValueFormatter::toText(['a' => [1, 2]]));

        $this->expectException(SinkException::class);
        $this->expectExceptionCode(DfCode::UnsupportedValue->value);
        ValueFormatter::toText(new \stdClass());
    }
}

enum BackedFixture: string
{
    case B = 'b';
}

enum PureFixture
{
    case Pure;
}
