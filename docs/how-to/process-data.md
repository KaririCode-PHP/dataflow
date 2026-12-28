# Process data

The first four recipes use local fixtures, so they can run without external services. Copy the PHP code after loading your Composer autoloader.

## CSV to JSON — filter, transform, validate

```php
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use KaririCode\DataFlow\DataFlow;

$input = tempnam(sys_get_temp_dir(), 'dataflow-in-');
$output = tempnam(sys_get_temp_dir(), 'dataflow-out-');

try {
    file_put_contents($input, "id,email,score\n1,ANA@example.com,0.9\n2,BOB@example.com,0.2\n");
    $result = DataFlow::pipeline()
        ->named('user-export')
        ->from(new CsvSource($input))
        ->withSchema(
            PipelineSchema::define()
                ->column('id',    SchemaType::Integer)
                ->column('email', SchemaType::String)
                ->column('score', SchemaType::Float)
                ->stripUnknownFields()
        )
        ->pipe(new FilterStage(fn($p) => $p['score'] > 0.5))
        ->pipe(new MapStage(fn($p) => [...$p, 'email' => strtolower($p['email'])]))
        ->pipe(SelectStage::fields('id', 'email', 'score'))
        ->into(new JsonSink($output))
        ->run();
    assert($result->writtenCount === 1);
    assert(json_decode(trim(file_get_contents($output)), true, flags: JSON_THROW_ON_ERROR)
        === ['id' => 1, 'email' => 'ana@example.com', 'score' => 0.9]);
} finally {
    unlink($input);
    unlink($output);
}
```

## Flat expansion — invoices to line items

```php
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\DataFlow;

$sink = new ArraySink();
$result = DataFlow::pipeline()
    ->named('invoice-items')
    ->from(new ArraySource([
        ['id' => 101, 'items' => [['sku' => 'A', 'draft' => false], ['sku' => 'B', 'draft' => true]]],
    ]))
    ->pipe(new FlatMapStage(
        fn($p) => array_map(
            fn($item) => ['invoice_id' => $p['id'], ...$item],
            $p['items']
        )
    ))
    ->pipe(DropStage::fields('internal_ref', 'draft'))
    ->into($sink)
    ->run();

assert($result->writtenCount === 2);
assert($sink->payloads() === [
    ['invoice_id' => 101, 'sku' => 'A'],
    ['invoice_id' => 101, 'sku' => 'B'],
]);
```

## GroupBy aggregation — revenue by country

```php
use KaririCode\DataFlow\Core\Aggregation\Avg;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\DataFlow;

$sink = new ArraySink();
$result = DataFlow::pipeline()
    ->named('revenue-by-country')
    ->from(new ArraySource([
        ['country' => 'BR', 'revenue' => '10.0'],
        ['country' => 'BR', 'revenue' => '20.0'],
    ]))
    ->withSchema(
        PipelineSchema::define()
            ->column('country', SchemaType::String)
            ->column('revenue', SchemaType::Float)
    )
    ->pipe(GroupByStage::byWith(
        fields:       ['country'],
        aggregations: [
            Sum::ofAs('revenue', 'total_revenue'),
            Avg::ofAs('revenue', 'avg_order'),
            new Count('orders'),
        ],
    ))
    ->into($sink)
    ->run();

assert($result->writtenCount === 1);
assert($sink->payloads() === [['country' => 'BR', 'total_revenue' => 30.0, 'avg_order' => 15.0, 'orders' => 2]]);
```

## Branch routing — valid vs rejected

```php
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\DataFlow;

$valid = new ArraySink();
$invalid = new ArraySink();
$result = DataFlow::pipeline()
    ->named('validated-import')
    ->from(new ArraySource([['email' => 'ana@example.com'], []]))
    ->withSchema(
        PipelineSchema::define()
            ->column('email', SchemaType::String)
            ->optional('phone', SchemaType::String)
    )
    ->into(BranchSink::validInvalid(
        valid:    $valid,
        invalid:  $invalid,
    ))
    ->run();

assert($result->deadLetterCount === 1);
assert(count($valid->records()) === 1);
assert(count($invalid->records()) === 1);
assert($invalid->records()[0]->isDeadLetter());
```

## Paginated HTTP source with rate limiting

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Configuration\HttpOptions;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Configuration\ThrottlePolicy;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Integration\RateLimiterBridge;

// $rateLimiter implements KaririCode\Contract\Resilience\RateLimiter.
$source = new RateLimiterBridge(
    new HttpSource(
        'https://api.example.com/orders?page={page}&per_page=100',
        static fn(array $body): array => $body['data'],
        HttpPagination::byPage(static fn(array $body, int $page): ?int => $body['meta']['has_more'] ? $page + 1 : null),
        new HttpOptions(timeoutSeconds: 10, allowedHosts: ['api.example.com']),
    ),
    $rateLimiter,
    new ThrottlePolicy(key: 'api:example', maxWaitSeconds: 30),
);

// Pass $source to the pipeline builder with the stages and sink of your application.
```

`allowedHosts` refuses any other host and stops redirects from being
followed (fail closed); a denied rate-limit decision waits for its
`retryAfter`, up to `maxWaitSeconds`.
