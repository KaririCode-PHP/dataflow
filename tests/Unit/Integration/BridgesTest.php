<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Integration;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Tests\Fixture\RecordingDispatcher;
use KaririCode\DataFlow\Tests\Fixture\RecordingLogger;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Core\RunContext;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Enum\StageOutcome;
use KaririCode\DataFlow\Integration\EventDispatcherBridge;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\MapperBridge;
use KaririCode\DataFlow\Integration\NormalizerBridge;
use KaririCode\DataFlow\Integration\SanitizerBridge;
use KaririCode\DataFlow\Integration\TransformerBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BridgesTest extends TestCase
{
    private function record(array $payload): ImmutableRecord
    {
        return new ImmutableRecord(0, $payload);
    }

    // ── ValidatorBridge ──────────────────────────────────────────────────

    #[Test]
    public function validatorBridgePassesOnValid(): void
    {
        $validator = new class {
            public function validate(array $data, array $rules): object
            {
                return new class {
                    public function isValid(): bool
                    {
                        return true;
                    }
                };
            }
        };

        $bridge = new ValidatorBridge($validator, ['email' => ['email']]);
        $result = $bridge->process($this->record(['email' => 'a@b.com']));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
    }

    #[Test]
    public function validatorBridgeDeadLettersOnInvalid(): void
    {
        $validator = new class {
            public function validate(array $data, array $rules): object
            {
                return new class {
                    public function isValid(): bool
                    {
                        return false;
                    }
                    public function getErrors(): array
                    {
                        return ['email' => ['Invalid']];
                    }
                };
            }
        };

        $bridge = new ValidatorBridge($validator, onFailure: ErrorPolicy::DeadLetter);
        $result = $bridge->process($this->record(['email' => 'bad']));

        $this->assertSame(StageOutcome::DeadLetter, $result->outcome);
    }

    #[Test]
    public function validatorBridgeRequiresValidateMethod(): void
    {
        $this->expectException(\KaririCode\DataFlow\Exception\StageException::class);
        new ValidatorBridge(new \stdClass());
    }

    // ── SanitizerBridge ──────────────────────────────────────────────────

    #[Test]
    public function sanitizerBridgeAppliesRules(): void
    {
        $sanitizer = new class {
            public function sanitize(array $data, array $rules): object
            {
                return new class ($data) {
                    public function __construct(private array $d) {}
                    public function getData(): array
                    {
                        return array_map('strtolower', $this->d);
                    }
                };
            }
        };

        $bridge = new SanitizerBridge($sanitizer, ['name' => ['lowercase']]);
        $result = $bridge->process($this->record(['name' => 'ALICE']));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertSame('alice', $result->record->payload()['name']);
    }

    // ── TransformerBridge ────────────────────────────────────────────────

    #[Test]
    public function transformerBridgeAppliesRules(): void
    {
        $transformer = new class {
            public function transform(array $data, array $rules): object
            {
                return new class ($data) {
                    public function __construct(private array $d) {}
                    public function getData(): array
                    {
                        return array_map(fn($v) => is_string($v) ? strtoupper($v) : $v, $this->d);
                    }
                };
            }
        };

        $bridge = new TransformerBridge($transformer, ['tag' => ['uppercase']]);
        $result = $bridge->process($this->record(['tag' => 'php']));

        $this->assertSame('PHP', $result->record->payload()['tag']);
    }

    // ── MapperBridge ─────────────────────────────────────────────────────

    // ── NormalizerBridge ─────────────────────────────────────────────────

    #[Test]
    public function normalizerBridgeNormalize(): void
    {
        $normalizer = new class {
            public function normalize(array $data, array $rules): object
            {
                return new class ($data) {
                    public function __construct(private array $d) {}
                    public function getData(): array
                    {
                        return $this->d;
                    }
                };
            }
        };

        $bridge = NormalizerBridge::normalize($normalizer, []);
        $result = $bridge->process($this->record(['x' => 1]));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
    }

    // ── LoggingBridge ────────────────────────────────────────────────────

    #[Test]
    public function loggingBridgePassesThroughResult(): void
    {
        $logger = new RecordingLogger();

        $inner  = new FilterStage(fn($p) => true);
        $bridge = new LoggingBridge($logger, $inner, logContinue: true);
        $result = $bridge->process($this->record(['x' => 1]));

        $this->assertSame(StageOutcome::Continue, $result->outcome);
        $this->assertCount(1, $logger->records); // debug for Continue (logContinue=true)
    }

    #[Test]
    public function loggingBridgeWarnsOnDeadLetter(): void
    {
        $logger = new RecordingLogger();

        $inner = new class implements \KaririCode\DataFlow\Contract\Stage {
            public function process(\KaririCode\DataFlow\Contract\DataRecord $record): StageResult
            {
                return StageResult::deadLetter($record, 'bad record');
            }
            public function name(): string
            {
                return 'inner';
            }
        };

        $bridge = new LoggingBridge($logger, $inner);
        $bridge->process($this->record(['x' => 1]));

        $this->assertCount(1, $logger->records);
        $this->assertSame(['warning', 'stage.dead_letter'], array_slice($logger->records[0], 0, 2));
    }

    // ── EventDispatcherBridge ────────────────────────────────────────────

    #[Test]
    public function eventDispatcherBridgeDispatchesStageExecuted(): void
    {
        $dispatcher = new RecordingDispatcher();

        $inner  = new FilterStage(fn($p) => true);
        $bridge = new EventDispatcherBridge($dispatcher, $inner);
        $bridge->beginRun(self::runContext());
        $bridge->process($this->record(['x' => 1]));

        $this->assertContains(\KaririCode\DataFlow\Event\StageExecuted::class, $dispatcher->classes());
    }

    #[Test]
    public function eventDispatcherBridgeEmitsDeadLetter(): void
    {
        $dispatcher = new RecordingDispatcher();

        $inner = new class implements \KaririCode\DataFlow\Contract\Stage {
            public function process(\KaririCode\DataFlow\Contract\DataRecord $record): StageResult
            {
                return StageResult::deadLetter($record, 'rejected');
            }
            public function name(): string
            {
                return 'inner';
            }
        };

        $bridge = new EventDispatcherBridge($dispatcher, $inner);
        $bridge->beginRun(self::runContext());
        $bridge->process($this->record(['x' => 1]));

        $this->assertContains(\KaririCode\DataFlow\Event\RecordDeadLettered::class, $dispatcher->classes());
    }

    private static function runContext(): RunContext
    {
        return RunContext::begin(
            PipelineBuilder::create()->named('test')->from(new ArraySource([]))->into(new ArraySink())->build(),
        );
    }
}
