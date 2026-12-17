<?php

declare(strict_types=1);

/**
 * Reproducible throughput/memory benchmark for kariricode/dataflow.
 *
 * Usage: php bench/run.php [records=200000]
 * Each scenario runs 3 times; the median throughput is reported. Peak
 * memory is measured in a fresh child process per scenario so scenarios
 * do not inherit each other's allocations.
 */

require __DIR__ . '/../vendor/autoload.php';

use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Sink\NullSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\Core\Stage\MapStage;

$n   = (int) ($argv[1] ?? 200_000);
$tmp = sys_get_temp_dir() . '/df-bench';
@mkdir($tmp);

$rows = static fn(int $count): GeneratorSource => new GeneratorSource(static function () use ($count): \Generator {
    for ($i = 0; $i < $count; ++$i) {
        yield ['id' => $i, 'group' => 'g' . ($i % 100), 'amount' => $i % 1_000, 'email' => 'u' . ($i % 50_000) . '@x.io'];
    }
});

$csv = "{$tmp}/input-{$n}.csv";
if (!is_file($csv)) {
    $h = fopen($csv, 'w');
    fputcsv($h, ['id', 'group', 'amount', 'email'], ',', '"', '');
    for ($i = 0; $i < $n; ++$i) {
        fputcsv($h, [$i, 'g' . ($i % 100), $i % 1_000, "u{$i}@x.io"], ',', '"', '');
    }
    fclose($h);
}

$scenarios = [
    'passthrough (generator → null)' => static fn() => DataFlow::pipeline()->from($rows($n))->into(new NullSink()),
    'filter + map'                   => static fn() => DataFlow::pipeline()->from($rows($n))
        ->pipe(new FilterStage(static fn(array $p): bool => $p['amount'] > 10))
        ->pipe(new MapStage(static fn(array $p): array => [...$p, 'cents' => $p['amount'] * 100]))
        ->into(new NullSink()),
    'csv → schema → jsonl file'      => static fn() => DataFlow::pipeline()->from(new CsvSource($csv))
        ->withSchema(PipelineSchema::define()->column('id', SchemaType::Integer)->column('amount', SchemaType::Float)->column('email', SchemaType::String))
        ->into(new JsonSink("{$tmp}/out.jsonl")),
    'dedup by field'                 => static fn() => DataFlow::pipeline()->from($rows($n))->pipe(DeduplicateStage::byField('email'))->into(new NullSink()),
    'group-by 100 groups (streaming)' => static fn() => DataFlow::pipeline()->from($rows($n))
        ->pipe(GroupByStage::byWith(['group'], [Sum::ofAs('amount', 'total')]))->into(new NullSink()),
];

if (isset($argv[2])) { // child mode: run one scenario, print throughput and peak memory
    $best = [];
    for ($run = 0; $run < 3; ++$run) {
        $result = $scenarios[$argv[2]]()->run();
        $best[] = $result->throughput();
    }
    sort($best);
    printf("%.0f %.1f\n", $best[1], memory_get_peak_usage(true) / 1_048_576);
    exit(0);
}

printf("PHP %s (%s), %s, opcache.enable_cli=%s, records=%d\n\n", PHP_VERSION, PHP_OS_FAMILY, php_uname('m'), ini_get('opcache.enable_cli') ?: '0', $n);
printf("%-34s %14s %12s\n", 'scenario', 'records/s', 'peak MiB');
foreach (array_keys($scenarios) as $name) {
    $out = trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " {$n} " . escapeshellarg($name)));
    [$rps, $mem] = explode(' ', $out) + ['?', '?'];
    printf("%-34s %14s %12s\n", $name, number_format((float) $rps), $mem);
}
