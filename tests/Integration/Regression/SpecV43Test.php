<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\DataFlow\Exception\SinkNotOpenException;
use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Core\StageResult;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorKind;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Exception\DataFlowException;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\PipelineException;
use KaririCode\DataFlow\Exception\SinkConfigurationException;
use KaririCode\DataFlow\Exception\SinkException;
use KaririCode\DataFlow\Exception\SourceException;
use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Integration\EventDispatcherBridge;
use KaririCode\DataFlow\Integration\EventDispatcherObserver;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\SanitizerBridge;
use KaririCode\DataFlow\Integration\TransformerBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;
use KaririCode\DataFlow\Core\Pipeline\BatchPipeline;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\Core\Source\XmlSource;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Tests\Fixture\RecordingDispatcher;
use KaririCode\DataFlow\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Behaviors introduced by the KaririCode Spec V4.3.3 migration (DataFlow 5.0.0).
 */
final class SpecV43Test extends TestCase
{
    // ── P5: one trace id correlates result, events and logs ──────────────

    #[Test]
    public function everyRunCarriesOneW3cTraceIdAcrossResultEventsAndLogs(): void
    {
        $logger     = self::logger();
        $dispatcher = self::dispatcher();
        $stage      = new LoggingBridge($logger, new EventDispatcherBridge($dispatcher, new MapStage(static fn(array $p): array => $p)), logContinue: true);

        $result = DataFlow::pipeline()->named('trace-check')
            ->from(new ArraySource([['a' => 1], ['a' => 2]]))
            ->pipe($stage)
            ->observedBy(new EventDispatcherObserver($dispatcher))
            ->into(new ArraySink())
            ->run();

        $trace = $result->traceId->value;
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $trace);
        self::assertStringContainsString("trace={$trace}", $result->summary());

        self::assertNotEmpty($dispatcher->events);
        foreach ($dispatcher->events as $event) {
            self::assertSame($trace, $event->run->traceId->value, $event::class . ' must carry the run trace id');
        }

        self::assertCount(2, $logger->records);
        foreach ($logger->records as [, , $context]) {
            self::assertSame($trace, $context['trace_id']);
            self::assertSame('trace-check', $context['pipeline']);
        }
    }

    #[Test]
    public function propagatedTraceIdIsReusedAndEachUnpropagatedRunGetsItsOwn(): void
    {
        $upstream   = '4bf92f3577b34da6a3ce929d0e0e4736';
        $propagated = DataFlow::pipeline()->withTraceId($upstream)->from(new ArraySource([[1]]))->into(new ArraySink())->run();
        self::assertSame($upstream, $propagated->traceId->value);

        $definition = PipelineBuilder::create()->from(new ArraySource([[1]]))->into(new ArraySink())->build();
        self::assertFalse(DataFlow::run($definition)->traceId->equals(DataFlow::run($definition)->traceId));
    }

    #[Test]
    public function invalidTraceIdFailsFastAsConfiguration(): void
    {
        try {
            DataFlow::pipeline()->withTraceId('00000000000000000000000000000000');
            self::fail('an all-zero trace id is invalid (W3C Trace Context)');
        } catch (PipelineException $e) {
            self::assertSame(ErrorKind::Configuration, $e->kind);
        }
    }

    // ── P5 / E-047: telemetry never carries data by default ──────────────

    #[Group('security')]
    #[Test]
    public function loggingBridgeRedactsExceptionMessagesUnlessOptedIn(): void
    {
        $failing = new MapStage(static fn(): never => throw new \RuntimeException('customer ana@example.org rejected'));

        foreach ([false, true] as $expose) {
            $logger = self::logger();
            $bridge = new LoggingBridge($logger, $failing, exposeExceptionMessages: $expose);

            try {
                $bridge->process(new ImmutableRecord(0, ['x' => 1]));
                self::fail('the inner exception must propagate');
            } catch (\RuntimeException) {
            }

            [$level, $message, $context] = $logger->records[0];
            self::assertSame(['error', 'stage.exception'], [$level, $message]);
            self::assertSame(StageProcessingFailedException::class, $context['error_class'], 'MapStage wraps foreign failures (Runtime family)');
            self::assertSame('Runtime', $context['error_kind']);
            self::assertSame($expose, str_contains((string) json_encode($context), 'ana@example.org'));
        }
    }

    #[Group('security')]
    #[Test]
    public function loggingBridgeReducesDeadLetterReasonsToTheirCode(): void
    {
        $logger = self::logger();
        $inner  = new class implements Stage {
            public function process(DataRecord $record): StageResult
            {
                return StageResult::deadLetter($record, '[DF_5111] Stage failed: card 4111111111111111 declined');
            }

            public function name(): string
            {
                return 'payments';
            }
        };

        (new LoggingBridge($logger, $inner))->process(new ImmutableRecord(0, []));

        [, , $context] = $logger->records[0];
        self::assertSame('DF_5111', $context['reason_code']);
        self::assertStringNotContainsString('4111', (string) json_encode($context));
    }

    // ── Rule engines: the result shapes the ecosystem actually ships ─────

    #[Test]
    public function sanitizerAndTransformerReadTheirFourXResultProperties(): void
    {
        $sanitizer = new class {
            public function sanitize(array $data, array $rules): object
            {
                return new class (array_map('trim', $data)) {
                    public function __construct(public readonly array $sanitizedData) {}
                };
            }
        };
        $transformer = new class {
            public function transform(array $data, array $rules): object
            {
                return new class (array_map('strtoupper', $data)) {
                    public function __construct(public readonly array $transformedData) {}
                };
            }
        };

        $record = new ImmutableRecord(0, ['name' => ' ana ']);
        $clean  = (new SanitizerBridge($sanitizer))->process($record)->record;

        self::assertSame(['name' => 'ana'], $clean->payload());
        self::assertSame(['name' => 'ANA'], (new TransformerBridge($transformer))->process($clean)->record->payload());
    }

    #[Test]
    public function sanitizerStillAcceptsThePreFourXGetter(): void
    {
        $engine = new class {
            public function sanitize(array $data, array $rules): object
            {
                return new class {
                    /** @return array<string, string> */
                    public function getSanitizedData(): array
                    {
                        return ['v' => 'clean'];
                    }
                };
            }
        };

        self::assertSame(['v' => 'clean'], (new SanitizerBridge($engine))->process(new ImmutableRecord(0, ['v' => 'x']))->record->payload());
    }

    #[Test]
    public function validatorAcceptsTheSpecV433PropertyShape(): void
    {
        $engine = new class {
            public function validate(array $data, array $rules): object
            {
                return new class {
                    public bool $isValid = false;

                    /** @var array<string, list<string>> */
                    public array $errors = ['email' => ['must be a valid address']];
                };
            }
        };

        $result = (new ValidatorBridge($engine))->process(new ImmutableRecord(0, ['email' => 'x']));

        self::assertTrue($result->record->isDeadLetter());
        self::assertStringContainsString('email', (string) $result->reason);
    }

    // ── ASVS 5.0 controls ────────────────────────────────────────────────

    #[Group('security')]
    #[Test]
    public function csvSinkNeutralisesFormulasOnlyWhenAsked(): void
    {
        $row = ['a' => '=1+2', 'b' => '@SUM(A1)', 'c' => '-5', 'd' => 'plain', 'e' => "\tcmd"];

        foreach ([true => "'=1+2,'@SUM(A1),-5,plain,\"'\tcmd\"", false => "=1+2,@SUM(A1),-5,plain,\"\tcmd\""] as $escape => $expected) {
            $path = tempnam(sys_get_temp_dir(), 'df-csv-');
            $sink = new CsvSink($path, escapeFormulas: (bool) $escape);
            $sink->open();
            $sink->write(new ImmutableRecord(0, $row));
            $sink->close();

            $lines = file($path, \FILE_IGNORE_NEW_LINES);
            unlink($path);
            self::assertSame($expected, $lines[1] ?? null, $escape ? 'escaped' : 'raw');
        }
    }

    #[Group('security')]
    #[Test]
    public function httpSourceRefusesHostsOutsideTheAllowlist(): void
    {
        try {
            new HttpSource('https://169.254.169.254/latest/meta-data', static fn(array $b): array => $b, options: new HttpOptions(allowedHosts: ['api.example.com']));
            self::fail('an unlisted host must be refused before any request');
        } catch (SourceException $e) {
            self::assertSame(ErrorKind::Configuration, $e->kind);
        }

        new HttpSource('https://API.example.com/v1', static fn(array $b): array => $b, options: new HttpOptions(allowedHosts: ['api.example.com']));
        $this->addToAssertionCount(1); // host comparison is case-insensitive
    }

    #[Group('fail-closed')]
    #[Group('security')]
    #[Test]
    public function httpHeadersWithLineBreaksAreRefused(): void
    {
        $this->expectException(SourceException::class);
        new HttpOptions(headers: ['X-Tenant' => "acme\r\nX-Injected: 1"]);
    }

    #[Group('fail-closed')]
    #[Group('security')]
    #[Test]
    public function xmlSourceNeverExpandsExternalEntities(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'df-xxe-');
        $xml    = tempnam(sys_get_temp_dir(), 'df-xml-');
        file_put_contents($secret, 'XXE-MARKER-7f3a');
        file_put_contents($xml, '<?xml version="1.0"?>' . "\n"
            . '<!DOCTYPE records [<!ENTITY xxe SYSTEM "file://' . $secret . '">]>' . "\n"
            . '<records><record><v>&xxe;</v></record></records>');

        try {
            $source = new XmlSource($xml, 'record');
            $source->open();
            $records = iterator_to_array($source->cursor());
            $source->close();

            self::assertCount(1, $records);
            self::assertStringNotContainsString('XXE-MARKER-7f3a', (string) json_encode($records[0]->payload()));
        } finally {
            unlink($secret);
            unlink($xml);
        }
    }

    // ── §8.1: state guards come with canX(); every failure has a kind ────

    #[Test]
    public function stateGuardsAreFailFastAndExposeACanXQuery(): void
    {
        $builder = PipelineBuilder::create()->from(new ArraySource([['a' => 1]]));
        self::assertFalse($builder->canBuild());
        self::assertTrue($builder->into(new ArraySink())->canBuild());

        $pipeline = null;
        $seen     = [];
        $probe    = new MapStage(static function (array $p) use (&$pipeline, &$seen): array {
            $seen[] = $pipeline instanceof BatchPipeline && $pipeline->isRunning();

            return $p;
        });
        $pipeline = new BatchPipeline($builder->pipe($probe)->into(new ArraySink())->build());
        self::assertFalse($pipeline->isRunning());
        $pipeline->run();
        self::assertSame([true], $seen);
        self::assertFalse($pipeline->isRunning());

        $sink = new CsvSink(sys_get_temp_dir() . '/df-never-opened.csv');
        self::assertFalse($sink->isOpen());

        try {
            $sink->write(new ImmutableRecord(0, ['a' => 1]));
            self::fail('write() before open() is a state guard breach');
        } catch (SinkException $e) {
            self::assertSame([DfCode::SinkNotOpen->value, ErrorKind::StateGuard], [$e->getCode(), $e->kind]);
        }
    }

    #[Test]
    public function everyExceptionFactoryDeclaresAnErrorKind(): void
    {
        foreach (glob(__DIR__ . '/../../../src/Exception/*Exception.php') ?: [] as $file) {
            $code = (string) file_get_contents($file);

            if (str_starts_with(basename($file), 'DataFlow') || preg_match('/^interface /m', $code) === 1) {
                continue;
            }

            // ADR-022: one class per failure fixes its kind and, in its private constructor, its code.
            self::assertMatchesRegularExpression('/public private\(set\) ErrorKind \$kind = ErrorKind::\w+;/', $code, basename($file) . ': the class fixes its kind');
            self::assertSame(1, preg_match_all('/errorCode: DfCode::\w+/', $code), basename($file) . ': the constructor fixes one DfCode case');
        }
    }

    #[Test]
    public function retryPolicySeesTheOriginalCauseNotTheWrapper(): void
    {
        $policy = new class implements RetryPolicy {
            /** @var list<class-string> */
            public array $seen = [];

            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                $this->seen[] = $error::class;

                return $attempt < 2;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return 0;
            }
        };

        $result = DataFlow::pipeline()
            ->from(new ArraySource([['a' => 1]]))
            ->pipe(new MapStage(static fn(): never => throw new \DomainException('upstream down')))
            ->withRetry($policy)
            ->onError(ErrorPolicy::DeadLetter)
            ->into(new ArraySink())
            ->run();

        self::assertSame([\DomainException::class, \DomainException::class], $policy->seen);
        self::assertSame(1, $result->deadLetterCount);
        self::assertInstanceOf(DataFlowException::class, SinkNotOpenException::named('x'));
    }

    // ── Fakes ────────────────────────────────────────────────────────────

    private static function logger(): RecordingLogger
    {
        return new RecordingLogger();
    }

    private static function dispatcher(): RecordingDispatcher
    {
        return new RecordingDispatcher();
    }
}
