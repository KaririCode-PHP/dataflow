<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Integration;

use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\MergeSource;
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\RenameStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class V41PipelineIntegrationTest extends TestCase
{
    // ── FlatMap in pipeline ──────────────────────────────────────────────

    #[Test]
    public function flatMapExpandsRecordsInPipeline(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->named('flat-map-test')
            ->from(new ArraySource([
                ['invoice_id' => 1, 'items' => [['sku' => 'A', 'qty' => 2], ['sku' => 'B', 'qty' => 1]]],
                ['invoice_id' => 2, 'items' => [['sku' => 'C', 'qty' => 3]]],
            ]))
            ->pipe(new FlatMapStage(fn($p) => array_map(
                fn($item) => ['invoice_id' => $p['invoice_id'], 'sku' => $item['sku'], 'qty' => $item['qty']],
                $p['items'],
            )))
            ->into($sink)
            ->run();

        $this->assertCount(3, $sink->records());
        $this->assertSame('A', $sink->records()[0]->payload()['sku']);
        $this->assertSame('C', $sink->records()[2]->payload()['sku']);
    }

    // ── Schema coercion in pipeline ──────────────────────────────────────

    #[Test]
    public function schemaCoercesTypesAndDeadLettersBadRecords(): void
    {
        $valid   = new ArraySink();
        $invalid = new ArraySink();
        $sink    = BranchSink::validInvalid($valid, $invalid);

        $schema = PipelineSchema::define()
            ->column('id', SchemaType::Integer)
            ->column('price', SchemaType::Float)
            ->column('name', SchemaType::String);

        DataFlow::pipeline()
            ->named('schema-coerce')
            ->from(new ArraySource([
                ['id' => '1',  'price' => '9.99',  'name' => 'Widget'],
                ['id' => 'xx', 'price' => '5.00',  'name' => 'Gadget'],  // bad id
                ['id' => '3',  'price' => '12.50', 'name' => 'Gizmo'],
            ]))
            ->withSchema($schema)
            ->onError(ErrorPolicy::DeadLetter)
            ->into($sink)
            ->run();

        $this->assertCount(2, $valid->records());
        $this->assertCount(1, $invalid->records());
        $this->assertSame(1, $valid->records()[0]->payload()['id']);
    }

    // ── Select + Drop + Rename in chain ──────────────────────────────────

    #[Test]
    public function fieldTransformationPipeline(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->named('field-transform')
            ->from(new ArraySource([
                ['first_name' => 'Alice', 'last_name' => 'Smith', 'password' => 'secret', 'email' => 'alice@x.com'],
            ]))
            ->pipe(DropStage::fields('password'))
            ->pipe(RenameStage::map(['first_name' => 'name', 'last_name' => 'surname']))
            ->pipe(SelectStage::fields('name', 'email'))
            ->into($sink)
            ->run();

        $payload = $sink->records()[0]->payload();
        $this->assertSame(['name' => 'Alice', 'email' => 'alice@x.com'], $payload);
    }

    // ── Limit in pipeline ────────────────────────────────────────────────

    #[Test]
    public function limitStopsAfterNRecords(): void
    {
        $sink = new ArraySink();

        $result = DataFlow::pipeline()
            ->named('limit-test')
            ->from(new ArraySource(array_map(fn($i) => ['i' => $i], range(1, 100))))
            ->pipe(new LimitStage(5))
            ->into($sink)
            ->run();

        $this->assertCount(5, $sink->records());
        $this->assertNotNull($result->stoppedReason);
    }

    // ── MergeSource in pipeline ──────────────────────────────────────────

    #[Test]
    public function mergeSourceCombinesTwoStreamsInPipeline(): void
    {
        $sink = new ArraySink();

        DataFlow::pipeline()
            ->named('merge-test')
            ->from(MergeSource::of(
                new ArraySource([['n' => 1], ['n' => 2]]),
                new ArraySource([['n' => 3], ['n' => 4]]),
            ))
            ->into($sink)
            ->run();

        $this->assertCount(4, $sink->records());
        $this->assertSame(
            [1, 2, 3, 4],
            array_map(fn($r) => $r->payload()['n'], $sink->records()),
        );
    }

    // ── Progress callback ────────────────────────────────────────────────

    #[Test]
    public function progressCallbackIsInvoked(): void
    {
        $ticks = [];

        DataFlow::pipeline()
            ->named('progress-test')
            ->from(new ArraySource(array_map(fn($i) => ['i' => $i], range(1, 10))))
            ->withBatchSize(3)
            ->withProgressReporter(function (int $processed, int $total) use (&$ticks) {
                $ticks[] = $processed;
            })
            ->into(new ArraySink())
            ->run();

        $this->assertNotEmpty($ticks);
        $this->assertSame(3, $ticks[0]); // first tick at batchSize=3
    }
}
