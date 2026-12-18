<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration\Regression;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Exception\DfCode;
use KaririCode\DataFlow\Exception\StageException;
use KaririCode\DataFlow\Integration\MapperBridge;
use KaririCode\DataFlow\Integration\ObjectNormalizerBridge;
use KaririCode\DataFlow\Core\Pipeline\PipelineBuilder;
use KaririCode\DataFlow\Provider\DataFlowServiceProvider;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ObjectMapper\ObjectMapper;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

/**
 * ADR-017: rows are hydrated and extracted by a normalizer (array ↔ object);
 * MapperBridge maps object → object. Checked against real implementations
 * (Symfony ObjectMapper and ObjectNormalizer) and against the shapes of
 * kariricode/mapper 3.1 and 4.x.
 */
final class MappingBridgesTest extends TestCase
{
    #[Test]
    public function rowsFlowThroughHydrateMapAndExtractWithRealImplementations(): void
    {
        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->from(new ArraySource([['name' => 'Ana', 'email' => 'ana@example.org'], ['name' => 'Rui', 'email' => 'rui@example.org']]))
            ->pipe(ObjectNormalizerBridge::hydrate(new ObjectNormalizer(), CustomerRow::class))
            ->pipe(new MapperBridge(new ObjectMapper(), CustomerEntity::class))
            ->pipe(ObjectNormalizerBridge::extract(new ObjectNormalizer()))
            ->into($sink)
            ->run();

        self::assertSame(0, $result->deadLetterCount);
        self::assertSame(
            [['name' => 'Ana', 'email' => 'ana@example.org', 'source' => 'import'], ['name' => 'Rui', 'email' => 'rui@example.org', 'source' => 'import']],
            $sink->payloads(),
        );
    }

    #[Test]
    public function unwrapsTheMappingResultOfKaririCodeMapper31And4x(): void
    {
        $fourX = new class {
            public function map(object $source, string $targetClass): object
            {
                return new class (self::entity($source)) {
                    public function __construct(public readonly object $target) {}
                };
            }

            public static function entity(object $source): CustomerEntity
            {
                $entity       = new CustomerEntity();
                $entity->name = strtoupper($source->name);

                return $entity;
            }
        };
        $threeOne = new class {
            public function map(object $source, string $targetClass): object
            {
                return new class ($source) {
                    public function __construct(private readonly object $source) {}

                    public function getTarget(): CustomerEntity
                    {
                        $entity       = new CustomerEntity();
                        $entity->name = strtolower($this->source->name);

                        return $entity;
                    }
                };
            }
        };
        $row       = new CustomerRow();
        $row->name = 'Ana';

        $upper = (new MapperBridge($fourX, CustomerEntity::class))->process(new ImmutableRecord(0, $row))->record->payload();
        $lower = (new MapperBridge($threeOne, CustomerEntity::class))->process(new ImmutableRecord(0, $row))->record->payload();

        self::assertInstanceOf(CustomerEntity::class, $upper);
        self::assertInstanceOf(CustomerEntity::class, $lower);
        self::assertSame(['ANA', 'ana'], [$upper->name, $lower->name]);
    }

    #[Test]
    public function payloadsOfTheWrongShapeAreRejectedWithTheFixInTheReason(): void
    {
        $result = DataFlow::pipeline()
            ->from(new ArraySource([['name' => 'Ana']]))
            ->pipe(new MapperBridge(new ObjectMapper(), CustomerEntity::class))
            ->into(new ArraySink())
            ->run();

        self::assertSame(1, $result->deadLetterCount);
        self::assertStringContainsString('ObjectNormalizerBridge::hydrate()', (string) $result->deadLetterRecords[0]->deadLetterReason());

        $hydrate = ObjectNormalizerBridge::hydrate(new ObjectNormalizer(), CustomerRow::class)->process(new ImmutableRecord(0, new CustomerRow()));
        $extract = ObjectNormalizerBridge::extract(new ObjectNormalizer())->process(new ImmutableRecord(0, ['a' => 1]));

        self::assertStringContainsString('the payload must be an array', (string) $hydrate->reason);
        self::assertStringContainsString('the payload must be an object', (string) $extract->reason);
    }

    #[Test]
    public function misconfigurationFailsFast(): void
    {
        $refused = [
            'no target class'      => static fn() => new MapperBridge(new ObjectMapper()),
            'unknown target class' => static fn() => new MapperBridge(new ObjectMapper(), 'No\\Such\\Entity'),
            'not a mapper'         => static fn() => new MapperBridge(new \stdClass(), CustomerEntity::class),
            'not a denormalizer'   => static fn() => ObjectNormalizerBridge::hydrate(new \stdClass(), CustomerRow::class),
            'not a normalizer'     => static fn() => ObjectNormalizerBridge::extract(new \stdClass()),
        ];

        foreach ($refused as $case => $build) {
            try {
                $build();
                self::fail("{$case} must be refused");
            } catch (StageException $e) {
                self::assertSame(DfCode::StageMisconfigured->value, $e->getCode(), $case);
            }
        }
    }

    #[Test]
    public function aMapperThatReturnsSomethingElseIsAConfigurationError(): void
    {
        $wrong = new class {
            public function map(object $source, string $targetClass): object
            {
                return new \stdClass();
            }
        };

        $this->expectException(StageException::class);
        $this->expectExceptionCode(DfCode::StageMisconfigured->value);
        (new MapperBridge($wrong, CustomerEntity::class))->process(new ImmutableRecord(0, new CustomerRow()));
    }

    #[Test]
    public function theServiceProviderRegistersThroughTheContractContainer(): void
    {
        $container = new class implements BindableContainer {
            /** @var array<string, callable|string|null> */
            public array $bound = [];

            public function get(string $id): mixed
            {
                $factory = $this->bound[$id];

                return is_callable($factory) ? $factory() : null;
            }

            public function has(string $id): bool
            {
                return isset($this->bound[$id]);
            }

            public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
            {
                $this->bound[$abstract] = $concrete;
            }

            public function instance(string $abstract, mixed $value): void {}
        };

        $provider = new DataFlowServiceProvider();
        $provider->register($container);
        $provider->boot();

        self::assertSame([PipelineBuilder::class], array_keys($container->bound));
        self::assertInstanceOf(PipelineBuilder::class, $container->get(PipelineBuilder::class));
    }
}

final class CustomerRow
{
    public string $name  = '';
    public string $email = '';
}

final class CustomerEntity
{
    public string $name   = '';
    public string $email  = '';
    public string $source = 'import';
}
