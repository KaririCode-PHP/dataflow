<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Integration\NormalizerBridge;
use KaririCode\DataFlow\Integration\ProcessorPipelineBridge;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regression (5.0.1): the bridges against the shapes the real components ship.
 *
 * processor-pipeline V4: `Pipeline::process(mixed $input): mixed`, failures as
 * PipelineExecutionException. kariricode/normalizer: NormalizerEngine returns
 * NormalizationResult, with getNormalizedData() in 3.1 and the
 * $normalizedData property in 4.x.
 */
final class BridgeShapesTest extends TestCase
{
    // ── ProcessorPipelineBridge ──────────────────────────────────────────

    #[Test]
    public function runsAProcessorPipelineV4WithASingleArgument(): void
    {
        $pipeline = new class {
            public function process(mixed $input): mixed
            {
                return array_map(static fn(mixed $v): mixed => is_string($v) ? strtolower(trim($v)) : $v, (array) $input);
            }
        };

        $sink = new ArraySink();
        DataFlow::pipeline()->from(new ArraySource([['email' => '  ANA@EXAMPLE.ORG ']]))
            ->pipe(new ProcessorPipelineBridge($pipeline))
            ->into($sink)
            ->run();

        self::assertSame([['email' => 'ana@example.org']], $sink->payloads());
    }

    #[Test]
    public function aPipelineFailureFollowsTheErrorPolicy(): void
    {
        $pipeline = new class {
            public function process(mixed $input): mixed
            {
                throw new \RuntimeException('stage 2 failed');
            }
        };

        $result = DataFlow::pipeline()->from(new ArraySource([['a' => 1]]))
            ->pipe(new ProcessorPipelineBridge($pipeline))
            ->into(new ArraySink())
            ->run();

        self::assertSame(1, $result->deadLetterCount);
        self::assertStringStartsWith('[DF_5111]', (string) $result->deadLetterRecords[0]->deadLetterReason());
    }

    #[Test]
    public function aResultWithErrorsAndProcessedDataIsUnwrapped(): void
    {
        $valid   = new ProcessorPipelineBridge(self::processorReturning(self::processingResult(['a' => 'clean'], [])));
        $invalid = new ProcessorPipelineBridge(self::processorReturning(self::processingResult([], ['a' => ['required' => 'a is required']])));

        self::assertSame(['a' => 'clean'], $valid->process(new ImmutableRecord(0, ['a' => 'x']))->record->payload());

        try {
            $invalid->process(new ImmutableRecord(0, ['a' => '']));
            self::fail('errors in the result make the record invalid');
        } catch (InvalidRecordException $e) {
            self::assertSame(['a: a is required'], $e->violations);
            self::assertStringNotContainsString('a is required', $e->getMessage(), 'what the processor reported stays out of the message (E-047)');
        }
    }

    #[Test]
    public function aResultThatSaysItHasNoErrorsIsBelieved(): void
    {
        $checked = self::processingResult(['a' => 'clean'], ['a' => []]);

        $result = (new ProcessorPipelineBridge(self::processorReturning($checked)))->process(new ImmutableRecord(0, ['a' => 'x']));

        self::assertSame(['a' => 'clean'], $result->record->payload());
    }

    #[Test]
    #[DataProvider('resultsWithAnotherHasErrors')]
    public function aHasErrorsThatDoesNotSpeakForTheWholeResultIsNotAsked(object $result): void
    {
        $bridge = new ProcessorPipelineBridge(self::processorReturning($result));

        self::assertSame(['a' => 'clean'], $bridge->process(new ImmutableRecord(0, ['a' => 'x']))->record->payload());
    }

    /** @return iterable<string, array{object}> 8.2.0 asked only a result of the contract's own type for hasErrors(). */
    public static function resultsWithAnotherHasErrors(): iterable
    {
        yield 'it needs an argument' => [new class {
            public function hasErrors(string $field): bool
            {
                return $field === 'a';
            }

            /** @return array<string, string> */
            public function getErrors(): array
            {
                return [];
            }

            /** @return array<string, string> */
            public function getProcessedData(): array
            {
                return ['a' => 'clean'];
            }
        }];
        yield 'it is protected' => [new class {
            protected function hasErrors(): bool
            {
                return false;
            }

            /** @return array<string, string> */
            public function getErrors(): array
            {
                return [];
            }

            /** @return array<string, string> */
            public function getProcessedData(): array
            {
                return ['a' => 'clean'];
            }
        }];
        yield 'it is private' => [new class {
            private function hasErrors(): bool
            {
                return false;
            }

            /** @return array<string, string> */
            public function getErrors(): array
            {
                return [];
            }

            /** @return array<string, string> */
            public function getProcessedData(): array
            {
                return ['a' => 'clean'];
            }
        }];
    }

    #[Test]
    public function theErrorsCountWhereHasErrorsIsPrivate(): void
    {
        $result = new class {
            private function hasErrors(): bool
            {
                return false;
            }

            /** @return array<string, string> */
            public function getErrors(): array
            {
                return ['a' => 'is required'];
            }

            /** @return array<string, string> */
            public function getProcessedData(): array
            {
                return ['a' => 'clean'];
            }
        };

        $this->expectException(InvalidRecordException::class);
        (new ProcessorPipelineBridge(self::processorReturning($result)))->process(new ImmutableRecord(0, ['a' => 'x']));
    }

    #[Test]
    public function theErrorsCountWithoutHasErrors(): void
    {
        $result = new class {
            /** @return array<string, string> */
            public function getErrors(): array
            {
                return ['a' => 'is required'];
            }
        };

        $this->expectException(InvalidRecordException::class);
        (new ProcessorPipelineBridge(self::processorReturning($result)))->process(new ImmutableRecord(0, ['a' => 'x']));
    }

    #[Test]
    public function theSecondArgumentNamesTheStage(): void
    {
        $echo  = self::processorReturning(['ok' => true]);
        $named = new ProcessorPipelineBridge($echo, 'named');

        self::assertSame('named', $named->name());
        self::assertSame(['ok' => true], $named->process(new ImmutableRecord(0, []))->record->payload());
    }

    // ── NormalizerBridge ─────────────────────────────────────────────────

    #[Test]
    public function readsNormalizationResultsOfBothShapes(): void
    {
        $fourX = new class {
            public function normalize(array $data, array $rules): object
            {
                return new class (['name' => strtoupper((string) $data['name'])]) {
                    public function __construct(public readonly array $normalizedData) {}
                };
            }
        };
        $threeOne = new class {
            public function denormalize(array $data, array $rules): object
            {
                return new class ($data) {
                    public function __construct(private readonly array $data) {}

                    /** @return array<string, mixed> */
                    public function getNormalizedData(): array
                    {
                        return [...$this->data, 'restored' => true];
                    }
                };
            }
        };

        $normalized   = NormalizerBridge::normalize($fourX, ['name' => ['uppercase']])->process(new ImmutableRecord(0, ['name' => 'ana']));
        $denormalized = NormalizerBridge::denormalize($threeOne)->process(new ImmutableRecord(0, ['name' => 'ANA']));

        self::assertSame([StageOutcome::Continue, ['name' => 'ANA']], [$normalized->outcome, $normalized->record->payload()]);
        self::assertSame(['name' => 'ANA', 'restored' => true], $denormalized->record->payload());
    }

    #[Test]
    public function anUnknownResultShapeIsStillAConfigurationError(): void
    {
        $engine = new class {
            public function normalize(array $data, array $rules): object
            {
                return new \stdClass();
            }
        };

        $this->expectException(StageException::class);
        $this->expectExceptionCode(DfCode::StageMisconfigured->value);
        NormalizerBridge::normalize($engine)->process(new ImmutableRecord(0, ['a' => 1]));
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private static function processorReturning(mixed $value): object
    {
        return new class ($value) {
            public function __construct(private readonly mixed $value) {}

            public function process(mixed $input): mixed
            {
                return $this->value;
            }
        };
    }

    /**
     * @param array<string, mixed>                $data
     * @param array<string, array<string, string>> $errors
     */
    private static function processingResult(array $data, array $errors): object
    {
        return new readonly class ($data, $errors) {
            /**
             * @param array<string, mixed>                $data
             * @param array<string, array<string, string>> $errors
             */
            public function __construct(private array $data, private array $errors) {}

            public function hasErrors(): bool
            {
                return array_filter($this->errors) !== [];
            }

            /** @return array<string, array<string, string>> */
            public function getErrors(): array
            {
                return $this->errors;
            }

            /** @return array<string, mixed> */
            public function getProcessedData(): array
            {
                return $this->data;
            }
        };
    }
}
