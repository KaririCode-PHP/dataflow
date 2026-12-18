<?php

declare(strict_types=1);

/*
 * The workload of the lane dataflow-pipeline, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): SPEC-001 §18 states throughput, so the
 * path every record takes is counted in instructions. Devkit passes the
 * number of passes in $argv[1] and counts the instructions of one steady
 * pass. A pass runs one batch pipeline over 1,000 records of four fields:
 * a schema coerces three of them, a FilterStage drops one record in ten, a
 * MapStage adds a field and a NullSink takes the rest. A run whose count of
 * records written differs from the expected one fails.
 */

namespace KaririCode\DataFlow\Tools\Quality;

use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\NullSink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\DataFlow;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the executor, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_RECORDS = 1_000;

$rows = [];
for ($i = 0; $i < LANE_RECORDS; ++$i) {
    $rows[] = ['id' => (string) $i, 'group' => 'g' . ($i % 100), 'amount' => (string) ($i % 1_000), 'email' => 'u' . $i . '@example.org'];
}

$schema = PipelineSchema::define()
    ->column('id', SchemaType::Integer)
    ->column('amount', SchemaType::Float)
    ->column('email', SchemaType::String);
$filter = new FilterStage(static fn(array $p): bool => $p['id'] % 10 !== 0);
$map = new MapStage(static fn(array $p): array => $p + ['cents' => (int) ($p['amount'] * 100)]);

$passes = (int) ($argv[1] ?? 1);
$written = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $result = DataFlow::pipeline()
        ->from(new ArraySource($rows))
        ->withSchema($schema)
        ->pipe($filter)
        ->pipe($map)
        ->into(new NullSink())
        ->run();
    $written += $result->writtenCount;
}

if ($written !== 900 * $passes) {
    fwrite(STDERR, sprintf("dataflow-pipeline: %d records written over %d passes\n", $written, $passes));
    exit(1);
}
