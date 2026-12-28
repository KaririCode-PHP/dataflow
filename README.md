# KaririCode DataFlow

[![CI](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dataflow)](https://packagist.org/packages/kariricode/dataflow)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](#conformance)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Synchronous ETL and streaming pipelines with schema coercion, dead-letter routing and checkpoints.

ETL/streaming pipeline orchestration for PHP 8.4+ — immutable records, generator
streaming, schema validation, FlatMap/GroupBy/BranchSink, HTTP/XML sources, and 12
KaririCode ecosystem bridges.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Sources and sinks](#sources-and-sinks)
- [Stages and schema](#stages-and-schema)
- [Execution, errors and resilience](#execution-errors-and-resilience)
- [Ecosystem bridges](#ecosystem-bridges)
- [Custom components](#custom-components)
- [Configuration](#configuration)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

KaririCode\DataFlow is the **orchestration layer** of the KaririCode data processing
ecosystem. It answers the question: *"How do I apply a sequence of transformations to a
large dataset without loading it all into memory?"*

### What DataFlow does

- Sources emit records one-by-one via PHP generators — peak memory stays flat as input grows (measured: 4 MiB for both 50 k and 400 k CSV rows; see SPEC-001 §18)
- Schema gate coerces and validates each record before the first stage
- Stages form an immutable pipeline; each stage receives an immutable record and returns a new one
- FlatMap expands one record into N; GroupBy aggregates; BranchSink routes to different outputs
- 12 ecosystem bridges: resilience bridges are typed on `kariricode/contract` ports; the rest are duck-typed, so no sibling package is required
- The dead-letter queue captures failed records without halting the pipeline

### What DataFlow delegates

| Responsibility | Handled by |
|---|---|
| Individual field validation rules | kariricode/validator |
| Field-level transformations | kariricode/transformer |
| Field normalisation | kariricode/normalizer |
| Field sanitisation | kariricode/sanitizer |
| Object hydration / extraction | kariricode/mapper |
| Attribute-driven processing chains | kariricode/processor-pipeline |
| Circuit breaking for external calls | kariricode/circuit-breaker |

## Requirements

- PHP >=8.4
- `ext-json`
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.2 or ^3.0
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0
- [psr/log](https://packagist.org/packages/psr/log) ^3.0
- [psr/simple-cache](https://packagist.org/packages/psr/simple-cache) ^3.0

## Installation

```bash
composer require kariricode/dataflow
```

**Requirements:** PHP 8.4+, `ext-json`, `kariricode/contract ^2.11` and the PSR-3, PSR-14 and
PSR-16 interfaces (`psr/log`, `psr/event-dispatcher`, `psr/simple-cache`): four
interface-only packages with no dependencies of their own; and
`kariricode/exception ^2.0.2` or `^3.0`, the exception bases, which builds on the contract
alone.

Optional extensions for additional sources/sinks:

```bash
# XML support
# php.ini: extension=xmlreader  extension=xmlwriter

# HTTP source
# php.ini: extension=curl
```

Optional ecosystem bridges (all via `composer suggest`):

```bash
composer require kariricode/validator          # ValidatorBridge
composer require kariricode/sanitizer         # SanitizerBridge
composer require kariricode/transformer       # TransformerBridge
composer require kariricode/normalizer        # NormalizerBridge, ObjectNormalizerBridge
composer require kariricode/mapper            # MapperBridge
composer require kariricode/circuit-breaker   # CircuitBreakerBridge
composer require kariricode/rate-limiter      # RateLimiterBridge
composer require kariricode/cache             # CachedSource
composer require kariricode/logging           # LoggingBridge
composer require kariricode/event-dispatcher  # EventDispatcherBridge
```

### Development setup

Contributors work from the committed `composer.lock`, resolved from
Packagist. Install [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
1.14.0 once, then run `composer install`, `kcode init` (the toolchain pinned
in `devkit.php`) and `composer check` (CONTRIBUTING.md, ADR-020).

### Upgrading from 7.x to 8.0

Every failure is one final class whose private constructor fixes its code,
and every rule has its own named constructor (KaririCode Specification
4.8.1 §8.4, ADR-022). `catch` of an area (`StageException`,
`SourceException`, …), of `DataFlowException` or of a contract family keeps
working; code that builds or names a 7.x class changes:

| 7.x | 8.0 |
|-----|-----|
| `PipelineConfigurationException::missingSource()` / `missingSink()` | `MissingSourceException::forPipeline()` / `MissingSinkException::forPipeline()` |
| `PipelineConfigurationException::invalidBatchSize()` | `InvalidBatchSizeException::belowOne()` |
| `PipelineConfigurationException::alreadyRunning()` | `PipelineAlreadyRunningException::named()` |
| `PipelineConfigurationException::invalidConfiguration()` | a rule of `PipelineConfigurationException`, such as `flushIntervalBelowOne()` |
| `PipelineRuntimeException::checkpointFailed()` | `CheckpointFailedException::notPersisted()` |
| `PipelineRuntimeException::stageFailed()` | `StageFailedException::halted()`, still a `PipelineException` |
| `PipelineValidationException::recordRejected()` | `RecordRejectedException::bySource()` or `bySchema()` |
| `StageRuntimeException::processingFailed()` | `StageProcessingFailedException::onRecord()` |
| `StageValidationException::recordInvalid()`, DF_5111 | a rule of `InvalidRecordException`, DF_5113, such as `violations()` |
| `StageConfigurationException::invalidConfiguration()` | a rule of `StageConfigurationException`, such as `limitBelowOne()` |
| `SourceRuntimeException::openFailed()` | `SourceOpenFailedException::forSource()` |
| `SourceRuntimeException::readError()` / `readFailed()` | `SourceReadFailedException::fromCause()`, or a rule such as `afterRow()` |
| `SourceNotFoundException::fileNotFound()` | `SourceFileNotFoundException::atPath()` |
| `SourceConfigurationException::invalidConfiguration()` / `cursorExhausted()` | a rule of `SourceConfigurationException` / `CursorExhaustedException::currentCalled()` |
| `SourceProtocolException::protocolError()` | a rule of `SourceProtocolException`, such as `statusNotOk()` |
| `SinkRuntimeException::writeFailed()` / `flushFailed()` | `SinkWriteFailedException::forSink()` / `SinkFlushFailedException::forSink()` |
| `SinkRuntimeException::ioFailed()`, DF_5131 | a rule of `SinkIoFailedException`, DF_5136, such as `shortWrite()` |
| `SinkValidationException::recordRejected()`, DF_5130 | a rule of `UnwritableRecordException`, DF_5135, such as `noRouteMatched()` |
| `SinkValidationException::unsupportedValue()` | `UnsupportedValueException::ofType()` |
| `SinkConfigurationException::invalidConfiguration()` / `notOpen()` | a rule of `SinkConfigurationException` / `SinkNotOpenException::named()` |
| `PolicyRouter::invalid($policy, $stage, $record, $reason)` | `PolicyRouter::invalid(policy: $policy, record: $record, error: $failure)`, with the `InvalidRecordException` of the rule |
| a message that repeats the cause, what a validator reported or a rejected value | the typed data of the failure (`$violations`, `$fields`, `$position`, `$status`, …) and `getPrevious()`; dead-letter reasons and the opt-in text of `LoggingBridge` still carry them |
| identifiers quoted `'name'` | quoted as JSON strings, `"name"` |

### Upgrading from 5.1 to 6.0

| 5.1 | 6.0 |
|-----|-----|
| `new RetryStrategy(…)`, `ExponentialBackoff` | any `RetryPolicy`, e.g. `BackoffRetryPolicy::default()` (kariricode/async-primitives) |
| a `RetryStrategy` retried every exception | with `BackoffRetryPolicy`, Validation, Configuration and state-guard failures are not retried |
| logger, dispatcher or cache "with the right methods" | a PSR-3 `LoggerInterface`, PSR-14 `EventDispatcherInterface`, PSR-16 `CacheInterface` |
| state guards in the `Runtime` family | `Configuration` family (never retried) |
| open circuit reported by `isOpen()` as a Validation failure | the breaker's `CallNotPermittedException` (Runtime, with `retryAfterSeconds`) wrapped as DF_5111 |
| `SourceException::fileNotFound()` and the other factories called on an area | the same factory on its final class: `SourceNotFoundException::fileNotFound()` (the Errors section lists each) |
| `SourceException::FILE_NOT_FOUND` and the other code constants | `DfCode::SourceFileNotFound->value`; `$e->errorCode` is the `DfCode` case |
| `DataFlowException`, `PipelineException`, `StageException`, `SourceException`, `SinkException` as classes | interfaces: `catch` and `instanceof` work as before, `new` and `extends` do not |
| every failure a `\RuntimeException` | the SPL parent follows the family: Configuration and Validation failures are `\LogicException`s (ADR-021) |
| `new ProcessorPipelineBridge($p, $ignored, 'name')` | `new ProcessorPipelineBridge($p, 'name')` |

### Upgrading from 5.0 to 5.1

| 5.0 | 5.1 |
|-----|-----|
| `new MapperBridge($mapper, Dto::class)` on array payloads | `ObjectNormalizerBridge::hydrate($normalizer, Row::class)` first; `MapperBridge` maps objects only |
| `new MapperBridge($mapper)` (extraction) | `ObjectNormalizerBridge::extract($normalizer)` |
| `get_class($e) === SourceException::class` | the class is a family leaf (`SourceNotFoundException`); use `instanceof` |
| `new SourceException(…)` | the area classes are abstract; use their factories |
| `kariricode/contract ^2.10` | `^2.11` (exception families, DI) |
| `DataFlowServiceProvider::bindings()` | also `register(BindableContainer)` / `boot()` |

### Upgrading from 4.x to 5.0

| 4.x | 5.0 |
|-----|-----|
| `new PipelineDefinition(source, stages, sink, mode: …, name: …)` | `new PipelineDefinition(source, stages, sink, new PipelineSettings(…))`, or the builder (unchanged) |
| `$definition->name` | `$definition->name()` |
| observer `onStart(PipelineDefinition $d)` | `onStart(RunContext $run)`; `onComplete`/`onFailure` also take `RunContext` |
| `->column('x', $t, required: false, default: $v)` | `->optional('x', $t, default: $v)` |
| `new CsvSource($p, hasHeaders: false, separator: ';')` | `new CsvSource($p, new CsvDialect(separator: ';', header: false))` |
| `new CsvSink($p, writeHeaders: …, saveMode: …)` | `new CsvSink($p, $saveMode, new CsvDialect(...), escapeFormulas: false)` |
| `new XmlSink($p, 'root', 'item', $mode)` | `new XmlSink($p, new XmlLayout('root', 'item'), $mode)` |
| `new HttpSource($url, $f, nextPageExtractor: …, headers: …)` | `new HttpSource($url, $f, HttpPagination::byPage(…), new HttpOptions(headers: …))` |
| `new RetryStrategy(baseDelayMs: …)`, `->execute()` | `new RetryStrategy(backoff: new ExponentialBackoff(…))`; the executor retries |
| `DataFlow::run($definition, $retry)` | `withRetry()` on the builder, then `DataFlow::run($definition)` |
| duck-typed rate limiter / circuit breaker | objects implementing `KaririCode\Contract\Resilience\*` |
| `new LoggingBridge($logger, $stage, 'name')` | `new LoggingBridge($logger, $stage)`; name and trace id come from the run |
| `EventDispatcherBridge::emitStarted()` & co. | `EventDispatcherObserver` |
| `write()` before `open()` → DF_5131 | DF_5134 (`StateGuard`), query `isOpen()` |
| HTTP status or invalid JSON → DF_5121 | DF_5125 (`Protocol`) |

### Upgrading from 4.1.x

4.1.x could not execute any pipeline (`BatchPipeline::run()` failed on its
first line), so the breaking changes below affect code that compiled but never
ran successfully:

- `getErrorCode(): string` was removed — use `getCode(): int`.
- `PipelineSchema::apply()` returns `SchemaResult` (`->record`, `->violations`,
  `->isValid()`), not an array.
- `PipelineResult::successRate()` now means *1 − dead letters / processed*.
- CSV sources and sinks default to RFC 4180 (`escape: ''`).
- `FlatMapStage::process()` throws; the executor uses `expand()`.
- `DeadLetterQueue::count()` includes records beyond capacity.

## Usage

### CSV to JSON — filter, transform, validate

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use KaririCode\DataFlow\DataFlow;

$result = DataFlow::pipeline()
    ->named('user-export')
    ->from(new CsvSource('/data/users.csv'))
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
    ->into(new JsonSink('/data/users-qualified.jsonl'))
    ->run();

echo $result->summary();
// processed=50000 written=31204 skipped=18796 dead-letter=0 elapsed=1.02s
```

### Flat expansion — invoices to line items

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Source\JsonSource;
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\FlatMapStage;
use KaririCode\DataFlow\DataFlow;

$result = DataFlow::pipeline()
    ->named('invoice-items')
    ->from(new JsonSource('/data/invoices.jsonl'))
    ->pipe(new FlatMapStage(
        fn($p) => array_map(
            fn($item) => ['invoice_id' => $p['id'], ...$item],
            $p['items']
        )
    ))
    ->pipe(DropStage::fields('internal_ref', 'draft'))
    ->into(new CsvSink('/data/line-items.csv'))
    ->run();
```

### GroupBy aggregation — revenue by country

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Aggregation\Avg;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Stage\GroupByStage;
use KaririCode\DataFlow\DataFlow;

$result = DataFlow::pipeline()
    ->named('revenue-by-country')
    ->from(new CsvSource('/data/orders.csv'))
    ->withSchema(
        PipelineSchema::define()
            ->column('country', SchemaType::String)
            ->column('revenue', SchemaType::Float)
    )
    ->pipe(GroupByStage::byWith(
        groupKeys:    ['country'],
        aggregations: [
            Sum::ofAs('revenue', 'total_revenue'),
            Avg::ofAs('revenue', 'avg_order'),
            new Count(),
        ],
    ))
    ->into(new JsonSink('/data/revenue-report.jsonl'))
    ->run();
```

### Branch routing — valid vs rejected

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\DataFlow;

$result = DataFlow::pipeline()
    ->named('validated-import')
    ->from(new CsvSource('/data/contacts.csv'))
    ->withSchema(
        PipelineSchema::define()
            ->column('email', SchemaType::String)
            ->optional('phone', SchemaType::String)
    )
    ->into(BranchSink::validInvalid(
        valid:    new JsonSink('/data/contacts-ok.jsonl'),
        invalid:  new CsvSink('/data/contacts-rejected.csv'),
    ))
    ->run();
```

### Paginated HTTP source with rate limiting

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

DataFlow::pipeline()->from($source)->...->run();
```

`allowedHosts` refuses any other host and stops redirects from being
followed (fail closed); a denied rate-limit decision waits for its
`retryAfter`, up to `maxWaitSeconds`.

## Sources and sinks

### Sources

| Source | Format | Memory | Notes |
|---|---|---|---|
| `ArraySource` | PHP array | O(n) | Testing, small datasets |
| `GeneratorSource` | PHP generator | O(1) | Custom lazy ingestion |
| `CsvSource` | CSV / TSV | O(1) | `fgetcsv` streaming |
| `JsonSource` | JSONL or JSON array | O(1) | Line-by-line or full load |
| `XmlSource` | XML file | O(1) | `XMLReader` streaming |
| `MergeSource` | N sources chained | O(1) | Exhausts in declaration order |
| `HttpSource` | Paginated REST API | O(1) | Page-based or cursor-based |
| `CachedSource` | Wraps any source | O(n) first / O(1) cached | PSR-16 store (e.g. kariricode/cache) |

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Configuration\CsvDialect;
use KaririCode\DataFlow\Configuration\HttpPagination;
use KaririCode\DataFlow\Core\Source\CachedSource;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Core\Source\HttpSource;
use KaririCode\DataFlow\Core\Source\JsonSource;
use KaririCode\DataFlow\Core\Source\MergeSource;
use KaririCode\DataFlow\Core\Source\XmlSource;

// PHP generator (database, API, custom I/O)
new GeneratorSource(function (): \Generator {
    foreach ($pdo->query('SELECT * FROM orders') as $row) {
        yield $row;
    }
}, name: 'orders-db', totalCount: 84_231);

// CSV
new CsvSource('/data/input.csv', new CsvDialect(separator: ';'));

// JSONL (one object per line)
new JsonSource('/data/events.jsonl');

// XML — stream element-by-element
new XmlSource('/data/catalogue.xml', recordElement: 'product');

// Merge N sources sequentially
MergeSource::of($csvSource, $jsonSource, $apiSource);

// HTTP with page-based pagination
new HttpSource(
    'https://api.example.com/products?page={page}',
    static fn(array $body): array => $body['items'],
    HttpPagination::byPage(static fn(array $body, int $page): ?int => $body['has_more'] ? $page + 1 : null),
);

// Cached in a PSR-16 store (TTL in seconds)
new CachedSource($expensiveSource, $cache, ttl: 3600);
```

### Sinks

| Sink | Format | Notes |
|---|---|---|
| `ArraySink` | PHP array | `->records()`, `->payloads()` — testing / fan-out |
| `NullSink` | /dev/null | Profiling, dry-run |
| `CsvSink` | CSV file | First record's keys become header row |
| `JsonSink` | JSONL file | One JSON object per line |
| `XmlSink` | XML file | `XMLWriter` streaming |
| `BranchSink` | Routes to N sinks | First-match predicate routing |

```php
// illustrative — $brSink comes from your application or an earlier example
use KaririCode\DataFlow\Configuration\XmlLayout;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\XmlSink;
use KaririCode\DataFlow\Enum\SaveMode;

// Collect to array
$sink = new ArraySink();
// ... run pipeline ...
$sink->payloads(); // array of payloads

// CSV with SaveMode
new CsvSink('/data/output.csv', saveMode: SaveMode::Overwrite);       // replace file
new CsvSink('/data/output.csv', saveMode: SaveMode::Append);          // append to file
new CsvSink('/data/output.csv', saveMode: SaveMode::IgnoreIfExists);  // skip if exists
new CsvSink('/data/output.csv', saveMode: SaveMode::ErrorIfExists);   // throw if exists

// XML
new XmlSink('/data/output.xml', new XmlLayout(rootElement: 'catalogue', recordElement: 'product'));

// CSV opened in a spreadsheet: neutralise formulas (= + - @ ...) — off by default
new CsvSink('/data/export.csv', escapeFormulas: true);

// Branch — custom predicates
BranchSink::pairs([
    [fn($r) => $r->payload()['country'] === 'BR', $brSink],
    [fn($r) => $r->payload()['country'] === 'US', $usSink],
    [fn($r) => true,                               $defaultSink],
]);
```

`IgnoreIfExists` preserves an existing destination and skips writes only while
that sink is open. Closing it ends the write lifecycle, as with other save modes.

## Stages and schema

### Stages

#### Field transformation (V4.1)

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\RenameStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;

// Retain only declared fields
SelectStage::fields('id', 'email', 'name')

// Remove declared fields
DropStage::fields('password', 'internal_token', 'draft')

// Rename fields
RenameStage::map(['first_name' => 'name', 'email_address' => 'email'])
```

#### FlatMap — expand one record to N (V4.1)

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\Stage\FlatMapStage;

// One invoice -> N line items
new FlatMapStage(fn($p) => array_map(
    fn($item) => ['invoice_id' => $p['id'], ...$item],
    $p['items']
))

// One user -> one record per tag
new FlatMapStage(fn($p) => array_map(
    fn($tag) => [...$p, 'tag' => $tag],
    $p['tags'] ?? []
))
```

#### GroupBy — aggregate groups (V4.1)

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\Aggregation\Avg;
use KaririCode\DataFlow\Core\Aggregation\Collect;
use KaririCode\DataFlow\Core\Aggregation\Count;
use KaririCode\DataFlow\Core\Aggregation\Max;
use KaririCode\DataFlow\Core\Aggregation\Sum;
use KaririCode\DataFlow\Core\Stage\GroupByStage;

// Simple count by key
GroupByStage::by('status')

// Multi-key with multiple aggregations
GroupByStage::byWith(
    groupKeys:    ['department', 'quarter'],
    aggregations: [
        Sum::ofAs('salary', 'payroll'),
        Avg::ofAs('salary', 'avg_salary'),
        new Count(),
        Max::of('salary'),
        Collect::uniqueOf('title'),
    ],
)
```

> **Note:** GroupByStage and SortStage implement `BufferingStage` (ADR-009) and
> emit after the source is exhausted — or after an upstream `LimitStage` stops it.
> GroupByStage aggregates incrementally (memory O(groups)); SortStage holds every
> record (O(N)), so filter upstream before sorting large inputs.

#### Flow control

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\Stage\LimitStage;
use KaririCode\DataFlow\Core\Stage\SortStage;

// Stop after first N records
new LimitStage(1000)

// Sort by field (BufferingStage — buffers full dataset)
SortStage::by('last_name')
SortStage::byDesc('created_at')
```

#### Classic stages

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Core\Stage\DeduplicateStage;
use KaririCode\DataFlow\Core\Stage\EnrichStage;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\Core\Stage\TapStage;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use KaririCode\DataFlow\Enum\ErrorPolicy;

// Predicate filter
new FilterStage(fn($p) => $p['country'] === 'BR')

// Payload transformation
new MapStage(fn($p) => [...$p, 'score' => round($p['raw'] / 100, 2)])

// Validation with policy
new ValidateStage(
    validator: fn($p) => isset($p['id'], $p['email']),
    policy: ErrorPolicy::DeadLetter,
)

// External data enrichment
new EnrichStage(fn($p) => ['company' => $repo->find($p['company_id'])?->name])

// Fingerprint-based deduplication
DeduplicateStage::byField('external_id')                  // single field
DeduplicateStage::byFields('email', 'tenant_id')          // composite key
new DeduplicateStage(fn($p) => md5($p['body']), capacity: 500_000) // custom

// Side-effect observer (no mutation)
new TapStage(fn(DataRecord $r) => $meter->increment('records.seen'))
```

### Schema validation

`PipelineSchema` runs as an implicit gate before stage 1. It coerces types and
enforces constraints without requiring an explicit stage in the chain.

```php
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;

$schema = PipelineSchema::define()
    ->column('id',         SchemaType::Integer)             // coerce '42' -> 42
    ->column('price',      SchemaType::Float)               // coerce '9.99' -> 9.99
    ->column('active',     SchemaType::Boolean)             // coerce '1' -> true
    ->column('created_at', SchemaType::DateTime)            // coerce ISO-8601 -> DateTimeImmutable
    ->column('email',      SchemaType::String)              // required (the default)
    ->column('notes',      SchemaType::String, nullable: true)
    ->optional('locale',   SchemaType::String, default: 'pt-BR') // absent -> 'pt-BR'
    ->stripUnknownFields()  // remove any column not declared above
    ->strict();             // disable coercion — type mismatch -> violation
```

| SchemaType | Default coercion | Strict check |
|---|---|---|
| `Integer` | trimmed `[+-]?digits` (leading zeros allowed), integral floats; overflow is a violation | `is_int()` |
| `Float` | ints and trimmed numeric strings | `is_float()` or `is_int()` |
| `Boolean` | `1/true/yes/on`, `0/false/no/off` (case-insensitive); ints 1/0 | `is_bool()` |
| `String` | int, float, bool, Stringable, BackedEnum, DateTimeInterface (ATOM) | `is_string()` |
| `DateTime` | DateTimeInterface, int epoch (UTC), ISO-8601 and `Y-m-d[ H:i:s]` forms; impossible dates rejected | `instanceof DateTimeImmutable` |
| `Any` | none | none |

Schema violations dispatch via the pipeline `ErrorPolicy` (default: `DeadLetter`).
Defaults are checked when declared and again under the active schema mode when
applied to absent fields. After enabling strict mode, an incompatible default
produces a violation rather than replacing the input payload.

## Execution, errors and resilience

### Pipeline modes

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\PipelineMode;

// Batch (default): flush every 500 records
DataFlow::pipeline()->inMode(PipelineMode::Batch)->withBatchSize(1000)...

// Stream: flush after every record (lowest latency)
DataFlow::pipeline()->inMode(PipelineMode::Stream)...

// MicroBatch: flush every N records OR every flushEvery() milliseconds, whichever first
DataFlow::pipeline()->inMode(PipelineMode::MicroBatch)->withBatchSize(100)->flushEvery(500)...
```

Progress reporting:

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\DataFlow;

DataFlow::pipeline()
    ->withProgress(fn(int $processed, int $written, int $dlq) =>
        printf("\rProcessed: %d  Written: %d  DLQ: %d", $processed, $written, $dlq)
    )
    ->withBatchSize(500)
    ...
    ->run();
```

### Error handling

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;

// Fail: halt immediately on any stage exception
DataFlow::pipeline()->onError(ErrorPolicy::Fail)...

// Skip: discard failed record; continue pipeline
DataFlow::pipeline()->onError(ErrorPolicy::Skip)...

// DeadLetter (default): quarantine failed record; continue pipeline
DataFlow::pipeline()->onError(ErrorPolicy::DeadLetter)...
```

Failure routing is uniform (ADR-010):

- a `StageException` **or any other exception** thrown by a stage (built-in or
  custom) is routed by the policy; foreign exceptions are wrapped as `DF_5111`;
- a `PipelineException` always halts the run;
- stage- and bridge-level policies win: `new ValidateStage($fn, ErrorPolicy::Fail)`
  halts even when the pipeline policy is `DeadLetter`;
- malformed source input (invalid JSON line, CSV row with the wrong number of
  fields) arrives as an already dead-lettered *poison record* carrying the raw
  data, and is routed by the same policy.

To persist dead letters, route them to a sink — the dead-letter-output pattern
of Apache Beam and Kafka Connect:

```php
// illustrative — $schema comes from your application or an earlier example
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\DataFlow;

DataFlow::pipeline()
    ->from(new CsvSource('/data/in.csv'))
    ->withSchema($schema)
    ->into(BranchSink::validInvalid(
        new CsvSink('/data/ok.csv'),
        new JsonSink('/data/dead-letters.jsonl'),   // raw record + reason
    ))
    ->run();
```

#### Inspecting the dead-letter queue

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\PipelineResult;
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\DataFlow;

$result = DataFlow::pipeline()...->run();

printf("Success rate: %.1f%%\n", $result->successRate() * 100);
printf("Throughput: %d rec/s\n", (int) $result->throughput());

foreach ($result->deadLetterRecords as $record) {
    printf(
        "Index %d | Reason: %s | Payload: %s\n",
        $record->index(),
        $record->deadLetterReason(),
        json_encode($record->payload()),
    );
}

// Group by failure reason for root-cause analysis
// (access via PipelineResult::deadLetterQueue if exposed,
//  or use BranchSink::validInvalid to write rejections to a separate file)
```

### Resilience

#### Retry policy

```php
// illustrative — a fragment of a larger file
use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\DataFlow\DataFlow;

DataFlow::pipeline()->withRetry(BackoffRetryPolicy::default())...->run();
// 3 attempts, exponential backoff with full jitter; never sooner than a breaker's retryAfterSeconds
```

`withRetry()` takes any `KaririCode\Contract\Resilience\RetryPolicy`; the policy decides and the
executor waits. The policy sees the stage's original exception. With
`BackoffRetryPolicy`, failures outside the contract and of the `Runtime`
family are retried; validation, configuration and state-guard failures are
not. Retries are off unless a policy is given; DataFlow does not depend on
kariricode/async-primitives.

#### Checkpoint — resumable pipelines

```php
// illustrative — $transform comes from your application or an earlier example
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\SaveMode;

$result = DataFlow::pipeline()
    ->from(new CsvSource('/data/users.csv'))
    ->pipe($transform)
    ->into(new JsonSink('/data/users.jsonl', saveMode: SaveMode::Append))
    ->withBatchSize(1_000)
    ->withCheckpoint(new Checkpoint('user-import', storageDir: '/var/checkpoints'))
    ->run();

$result->wasResumed();      // true when a previous run crashed
$result->resumedFromIndex;  // last durably flushed source index of that run
```

The executor skips records up to the saved index, saves the last source index
after every flushed batch (atomic write + rename) and clears the checkpoint on
success. Delivery is **at-least-once**: records after the last save are
re-emitted, so pair it with an append-mode or idempotent sink. A checkpoint
cannot be combined with GroupBy/Sort (rejected at build time, `DF_5104`).

#### Lifecycle observers

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Contract\PipelineObserver;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Integration\EventDispatcherObserver;

DataFlow::pipeline()
    ->withTraceId($incomingTraceId)                              // optional: join the caller's W3C trace
    ->observedBy(new EventDispatcherObserver($psr14Dispatcher)) // PipelineStarted/Completed/Failed
    ->observedBy($myMetricsObserver)                            // implements PipelineObserver
    ...
```

Observers receive a `RunContext` (`traceId`, `definition`, `startedAt`);
the same trace id is on the result (`$result->traceId->value`), every
event and every `LoggingBridge` entry. Observers are fail-open: an
exception inside an observer never changes the outcome of a run.

## Ecosystem bridges

Resilience bridges are typed on `kariricode/contract` ports
(`RateLimiter`, `CircuitBreaker`, `RetryPolicy`); logging, events and caching
on PSR-3, PSR-14 and PSR-16. The rule-engine bridges and the meter are
duck-typed (`method_exists()` checked in the constructor), so no sibling
package is required: install only what you use.

### Data processing bridges

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Integration\MapperBridge;
use KaririCode\DataFlow\Integration\NormalizerBridge;
use KaririCode\DataFlow\Integration\SanitizerBridge;
use KaririCode\DataFlow\Integration\TransformerBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;

// Apply kariricode/validator rules to each record
new ValidatorBridge($validator, ['email' => ['email', 'max_length:255']])

// Apply kariricode/sanitizer rules
new SanitizerBridge($sanitizer, ['name' => ['trim', 'lowercase']])

// Apply kariricode/transformer rules
new TransformerBridge($transformer, ['tag' => ['snake_case']])

// Normalise fields via kariricode/normalizer
NormalizerBridge::normalize($normalizer, ['date' => ['datetime']])

// Hydrate array -> object or extract object -> array
new MapperBridge($mapper, UserEntity::class)            // object → object (ADR-017)
```

> **Rows and objects (ADR-017).** A row becomes an object at the boundary,
> objects map to other objects in between, and the result goes back to a
> row. `ProcessorPipelineBridge` runs a processor-pipeline V4 `Pipeline`
> directly.
>
> ```php
use KaririCode\DataFlow\Integration\MapperBridge;
use KaririCode\DataFlow\Integration\ObjectNormalizerBridge;

> ->pipe(ObjectNormalizerBridge::hydrate($normalizer, CustomerRow::class)) // array → object
> ->pipe(new MapperBridge($mapper, Customer::class))                       // object → object
> ->pipe(ObjectNormalizerBridge::extract($normalizer))                     // object → array
> ```

### Observability bridges

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Event\StageExecuted;
use KaririCode\DataFlow\Integration\EventDispatcherBridge;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\ObservabilityBridge;

// Log each stage outcome (PSR-3) with trace_id; messages redacted by default
new LoggingBridge($logger, $innerStage)
new LoggingBridge($logger, $innerStage, exposeExceptionMessages: true) // opt in

// Stage-level events (PSR-14): StageExecuted, RecordDeadLettered
// (lifecycle events come from EventDispatcherObserver)
new EventDispatcherBridge($dispatcher, $innerStage)

// Record metrics
new ObservabilityBridge($innerStage, $observability->meter('dataflow'))
```

### Reliability bridges

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Configuration\ThrottlePolicy;
use KaririCode\DataFlow\Core\Source\CachedSource;
use KaririCode\DataFlow\Integration\CircuitBreakerBridge;
use KaririCode\DataFlow\Integration\RateLimiterBridge;

// Protect an external call; an open circuit follows the pipeline ErrorPolicy
new CircuitBreakerBridge($enrichStage, $circuitBreaker)            // Contract\Resilience\CircuitBreaker

// Throttle an HTTP source
new RateLimiterBridge($httpSource, $rateLimiter, new ThrottlePolicy(key: 'api:orders'))

// Cache source results in a PSR-16 store (TTL in seconds)
new CachedSource($httpSource, $cache, ttl: 300)
```

### Bridge stacking

Cross-cutting concerns compose via decoration — no inheritance required:

```php
// illustrative — $logger comes from your application or an earlier example
use KaririCode\DataFlow\Integration\CircuitBreakerBridge;
use KaririCode\DataFlow\Integration\EventDispatcherBridge;
use KaririCode\DataFlow\Integration\LoggingBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;

$stage = new LoggingBridge(
    logger: $logger,
    inner: new EventDispatcherBridge(
        dispatcher: $dispatcher,
        inner: new CircuitBreakerBridge(
            inner: new ValidatorBridge($validator, $rules),
            circuitBreaker: $cb,
        ),
    ),
);
```

## Custom components

### Custom Stage

```php
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

final class CurrencyConversionStage implements Stage
{
    public function __construct(
        private readonly ExchangeRateService $rates,
        private readonly string $targetCurrency,
    ) {}

    public function process(DataRecord $record): StageResult
    {
        $payload = $record->payload();
        $rate    = $this->rates->getRate($payload['currency'], $this->targetCurrency);

        return StageResult::continue($record->withPayload([
            ...$payload,
            'amount'   => round($payload['amount'] * $rate, 2),
            'currency' => $this->targetCurrency,
        ]));
    }

    public function name(): string
    {
        return "currency-to-{$this->targetCurrency}";
    }
}
```

### Custom FlatMap Stage (1 → N)

```php
// illustrative — a fragment that needs the surrounding application
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\ExpandingStage;
use KaririCode\DataFlow\Core\ImmutableRecord;

final class SplitTagsStage implements ExpandingStage
{
    public function expand(DataRecord $record): array
    {
        $payload = $record->payload();
        return array_map(
            fn(string $tag) => new ImmutableRecord(
                $record->index(),
                [...$payload, 'tag' => $tag],
            ),
            explode(',', $payload['tags'] ?? ''),
        );
    }

    public function name(): string { return 'split-tags'; }
}
```

### Custom Source

```php
use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;

final class DatabaseSource implements Source
{
    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $sql,
    ) {}

    public function open(): void {}

    public function cursor(): DataCursor
    {
        $stmt = $this->pdo->query($this->sql);
        $i    = 0;

        return new DataCursor((function () use ($stmt, &$i): \Generator {
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                yield new ImmutableRecord($i++, $row);
            }
        })());
    }

    public function count(): ?int { return null; }
    public function close(): void {}
    public function name(): string { return 'database'; }
}
```

### Custom Aggregation

```php
use KaririCode\DataFlow\Contract\Aggregation;

final class Percentile95 implements Aggregation
{
    /** @var float[] */
    private array $values = [];

    public function __construct(
        private readonly string $field,
        private readonly string $output,
    ) {}

    public function accumulate(mixed $value): void
    {
        if (is_numeric($value)) {
            $this->values[] = (float) $value;
        }
    }

    public function result(): mixed
    {
        if (empty($this->values)) {
            return null;
        }
        sort($this->values);
        $idx = (int) ceil(0.95 * count($this->values)) - 1;
        return $this->values[$idx];
    }

    public function reset(): void     { $this->values = []; }
    public function outputField(): string { return $this->output; }
    public function sourceField(): ?string { return $this->field; }
}
```

## Configuration

Every option is a builder (or `DataFlow::pipeline()`) method; `build()`
groups them into `PipelineSettings` (SPEC-001 §4). The defaults are checked
by `SettingsContractTest`.

| Method | Setting | Default |
|--------|---------|---------|
| `named()` | pipeline name (logs, events, checkpoint file) | `'unnamed'` |
| `inMode()` | `PipelineMode`: Batch, MicroBatch or Stream | Batch |
| `withBatchSize()` | records per flush and checkpoint boundary | 500 |
| `flushEvery()` | MicroBatch flush interval, ms | 1 000 |
| `onError()` | `ErrorPolicy`: DeadLetter, Skip or Fail | DeadLetter |
| `withRetry()` | any `Contract\Resilience\RetryPolicy`, e.g. `BackoffRetryPolicy::default()` | none |
| `withDeadLetterCapacity()` | dead letters retained in memory | 10 000 |
| `withCheckpoint()` | resumable runs (ADR-011) | none |
| `withSchema()` | `PipelineSchema` gate before the stages | none |
| `observedBy()` | `PipelineObserver` list | none |
| `withProgressReporter()` | `callable(int $processed, int $total)` | none |
| `withTraceId()` | W3C trace id to join an upstream trace | generated per run |

kariricode/framework 6.1 boots `DataFlowServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one.

## Limits

- `GroupByStage` and `SortStage` buffer the whole dataset in memory before they emit ([ADR-009](docs/adr/ADR-009-buffering-stage.md)).
- The dead-letter queue keeps a bounded number of records in memory; durable storage is out of its scope, so route dead letters to a sink ([ADR-004](docs/adr/ADR-004-dead-letter-queue.md)).
- Records are immutable arrays: each change copies the payload, O(n) in its size ([ADR-001](docs/adr/ADR-001-immutable-record.md)).
- `HttpSource` reaches any host unless `HttpOptions::$allowedHosts` is set ([SECURITY.md](SECURITY.md)).

## Architecture

```
DataFlow::pipeline()
    ->from(Source)           ← CSV, JSON, XML, HTTP, array, generator
    ->withSchema($schema)    ← coerce + validate before stage 1
    ->pipe(Stage)            ← filter, map, flatMap, groupBy, select, ...
    ->pipe(Stage)            ← any number of stages
    ->into(Sink)             ← CSV, JSON, XML, branch, array, null
    ->run()                  → PipelineResult
```

Every record is an `ImmutableRecord` — a PHP 8.4 `readonly` class. Each stage receives
a record and returns a `StageResult` with a flow directive: `Continue`, `Skip`,
`DeadLetter`, or `Stop`. No record is ever mutated in place.

Stages that need the full dataset (GroupBy, Sort) implement `BufferingStage` — the
pipeline executor calls `finalize()` after the source is exhausted (ADR-009).

### Design records

| Document | Description |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-dataflow.md) | Full specification: architecture, contracts, modes, error model, measured gates |
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | Spec 4.8.1 compliance: every gate measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | Spec 4.6.0 compliance: every gate measured |
| [QD-V433-COMPLIANCE](docs/quality/QD-V433-COMPLIANCE.md) | Spec V4.3.3 compliance: every gate measured, every judgment call |
| [ADR-001](docs/adr/ADR-001-immutable-record.md) | Why records are PHP 8.4 `readonly` — alternatives and trade-offs |
| [ADR-002](docs/adr/ADR-002-generator-streaming.md) | Generator-backed O(1) streaming — design rationale |
| [ADR-003](docs/adr/ADR-003-stage-outcome-model.md) | StageOutcome enum — why not exceptions or booleans |
| [ADR-004](docs/adr/ADR-004-dead-letter-queue.md) | Dead-letter queue: bounded retention, exact totals |
| [ADR-005](docs/adr/ADR-005-duck-typed-bridges.md) | Duck-typed bridges (narrowed by ADR-014) |
| [ADR-006](docs/adr/ADR-006-schema-validation.md) | Schema as pre-stage gate — coercion vs strict mode |
| [ADR-007](docs/adr/ADR-007-branch-and-groupby.md) | BranchSink first-match routing + GroupByStage aggregation contract |
| [ADR-008](docs/adr/ADR-008-ecosystem-bridge-pattern.md) | Bridge taxonomy for the ecosystem integrations |
| [ADR-009](docs/adr/ADR-009-buffering-stage.md) | BufferingStage contract for GroupBy/Sort finalize-after-exhaustion |
| [ADR-010](docs/adr/ADR-010-error-handling-and-dead-letter-routing.md) | Failure routing and dead-letter sinks |
| [ADR-011](docs/adr/ADR-011-run-lifecycle-state-checkpoints-observers.md) | Run lifecycle: stateful stages, checkpoints, observers |
| [ADR-012](docs/adr/ADR-012-arfa-conformance-and-error-codes.md) | Integer error codes 5100-5199 (level naming superseded) |
| [ADR-013](docs/adr/ADR-013-spec-v433-migration.md) | Migration to Spec V4.3.3: levels, error kinds, budgets, gates |
| [ADR-014](docs/adr/ADR-014-resilience-through-contract-ports.md) | Resilience through `kariricode/contract` ports |
| [ADR-015](docs/adr/ADR-015-run-context-and-telemetry-redaction.md) | Run context, trace correlation and telemetry redaction |
| [ADR-016](docs/adr/ADR-016-supply-chain-and-path-repository.md) | Supply chain: committed lock, SBOM, pinned CI, contract path repository (superseded by ADR-020) |
| [ADR-017](docs/adr/ADR-017-mapping-and-normalization-bridges.md) | Mapping and normalization bridges: hydrate, map, extract |
| [ADR-018](docs/adr/ADR-018-contract-exception-families.md) | kariricode/contract exception families |
| [ADR-019](docs/adr/ADR-019-ecosystem-retry-psr-and-state-guards.md) | Ecosystem retry policy, PSR collaborators, state-guard family |
| [ADR-020](docs/adr/ADR-020-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit, lock from Packagist |
| [ADR-021](docs/adr/ADR-021-exceptions-on-the-family-bases.md) | Failures on the kariricode/exception bases, codes in DfCode, areas as interfaces |
| [ADR-022](docs/adr/ADR-022-one-class-per-failure.md) | One final class per failure, one named constructor per rule, typed data instead of text (Specification 4.8.1) |
| [Competitive Analysis](docs/COMPETITIVE_ANALYSIS.md) | Gap analysis vs flow-php and php-etl |

## Ecosystem

```
                 kariricode/contract (interfaces only)
                 Resilience: RateLimiter · CircuitBreaker · RetryPolicy
                                   ▲ typed (ADR-014)
                                   │
 validator, sanitizer,        ┌──────────┐        PSR-3 logger
 transformer, normalizer, ◀── │ DataFlow │ ──▶   PSR-14 dispatcher
 mapper, processor-pipeline   └──────────┘        PSR-16 cache (typed)
 (duck-typed, ADR-005)                            meter (duck-typed)
```

DataFlow consumes the other components and nothing depends on it. It is a
synchronous ARFA 1.3 L1 component; its error codes are 5100-5199. Its runtime
dependencies are `kariricode/contract` and the PSR-3, PSR-14 and PSR-16
interfaces, all interface-only; every engine is optional and is checked when
its bridge is built. Retries use any contract `RetryPolicy`, typically
kariricode/async-primitives' `BackoffRetryPolicy`.

## Errors

`getCode()` returns the integer; every message starts with the bracketed code,
e.g. `[DF_5110] Stage "validate" failed.`. DataFlow owns the range
5100-5199 of the KaririCode ecosystem allocation.

```php
// illustrative — $pipeline comes from your application or an earlier example
use KaririCode\DataFlow\Exception\InvalidRecordException;
use KaririCode\DataFlow\Exception\StageFailedException;

try {
    $pipeline->run();
} catch (StageFailedException $e) {
    $failure = $e->getPrevious();                 // what the stage threw
    if ($failure instanceof InvalidRecordException) {
        $violations = $failure->violations;       // what the validator reported
    }
}
```

Every failure is one final class (KaririCode Specification 4.8.1 §8.4,
ADR-022) on the kariricode/exception base of one `kariricode/contract`
family (`Contract\Exception\Validation`, `NotFound`, `Configuration`,
`Protocol` or `Runtime`), so an edge maps it without knowing DataFlow. Its
private constructor fixes its `DfCode` case (`$e->errorCode`), `$e->kind`
(`ErrorKind`) refines the family, and each named constructor states one
rule. What varies is typed data on the failure, never text in the message:
no message repeats a value of a record, a dependency's text or what a
validator reported (E-047); the dependency's failure stays the previous
exception. State guards belong to `Configuration` and are never retried
(ADR-019, ADR-021). `catch (SourceException $e)` catches every source
failure, and a halt under the Fail policy (DF_5110) is a `PipelineException`.
Every state guard has a query that avoids it: `isRunning()`, `canBuild()`,
`valid()`, `isOpen()`.

| Code | Class | Kind | Named constructors |
|------|-------|------|--------------------|
| 5100 | `MissingSourceException` | Configuration | `forPipeline()` |
| 5101 | `MissingSinkException` | Configuration | `forPipeline()` |
| 5102 | `InvalidBatchSizeException` | Configuration | `belowOne()` |
| 5103 | `PipelineAlreadyRunningException` | StateGuard | `named()` |
| 5104 | `PipelineConfigurationException` | Configuration | `flushIntervalBelowOne()`, `deadLetterCapacityNegative()`, `observersNotAList()`, `stagesNotAList()`, `checkpointWithBufferingStage()`, `invalidColumnDefault()`, `negativeRecordCounts()`, `malformedTraceId()` |
| 5105 | `CheckpointFailedException` | Runtime | `notPersisted()` |
| 5106 | `RecordRejectedException` | Validation | `bySource()`, `bySchema()` |
| 5110 | `StageFailedException` | Runtime | `halted()` |
| 5111 | `StageProcessingFailedException` | Runtime | `onRecord()` |
| 5112 | `StageConfigurationException` | Configuration | `undecoratable()`, `limitBelowOne()`, `capacityBelowOne()`, `noDeduplicationField()`, `expandOnly()`, `noGroupKey()`, `aggregationNotAnAggregation()`, `aggregationOutputsCollide()`, `validatorResultUnsupported()`, `circuitBreakerResultUnsupported()`, `mapperMethodMissing()`, `mapperTargetClassMissing()`, `mapperResultUnsupported()`, `normalizerMethodMissing()`, `denormalizerMissing()`, `objectNormalizerMissing()`, `normalizerResultUnsupported()`, `bridgeResultUnsupported()`, `processorMethodMissing()`, `sanitizerMethodMissing()`, `transformerMethodMissing()`, `validatorMethodMissing()`, `validatorResultUnreadable()` |
| 5113 | `InvalidRecordException` | Validation | `expansionNotRecords()`, `expanderNotIterable()`, `payloadNotAnArray()`, `payloadNotAnObject()`, `mapperNeedsAnObject()`, `renameWouldOverwrite()`, `violations()` |
| 5120 | `SourceOpenFailedException` | Runtime | `forSource()` |
| 5121 | `SourceReadFailedException` | Runtime | `fromCause()`, `fileNotReadable()`, `fileNotOpened()`, `afterRow()`, `afterLine()`, `duplicateHeader()`, `notAnArray()`, `xmlNotOpened()`, `malformedXml()`, `xmlElementNotExpanded()`, `curlNotInitialised()`, `curlFailed()`, `requestFailed()`, `rateLimitExceeded()` |
| 5122 | `SourceFileNotFoundException` | NotFound | `atPath()` |
| 5123 | `SourceConfigurationException` | Configuration | `csvDialectInvalid()`, `timeoutBelowOne()`, `headerHasLineBreak()`, `paginationAmbiguous()`, `maxPagesBelowOne()`, `throttleOutOfRange()`, `ttlBelowOne()`, `cacheKeyNotDerivable()`, `skipRowsNegative()`, `factoryNotIterable()`, `schemeUnsupported()`, `hostNotAllowed()`, `xmlExtensionsMissing()` |
| 5124 | `CursorExhaustedException` | StateGuard | `currentCalled()` |
| 5125 | `SourceProtocolException` | Protocol | `paginationStalled()`, `cursorRepeated()`, `invalidJsonBody()`, `statusNotOk()` |
| 5130 | `SinkWriteFailedException` | Runtime | `forSink()` |
| 5131 | `SinkFlushFailedException` | Runtime | `forSink()` |
| 5132 | `SinkConfigurationException` | Configuration | `xmlLayoutNamesEmpty()`, `noRoute()`, `routeMalformed()`, `xmlWriterMissing()`, `appendUnsupported()`, `invalidRootElement()` |
| 5133 | `UnsupportedValueException` | Validation | `ofType()`, `notJsonEncodable()`, `arrayInAttribute()` |
| 5134 | `SinkNotOpenException` | StateGuard | `named()` |
| 5135 | `UnwritableRecordException` | Validation | `noRouteMatched()`, `payloadNotAnArray()`, `fieldsNotInHeader()`, `fieldNotWritable()`, `notJsonEncodable()`, `notXmlWritable()` |
| 5136 | `SinkIoFailedException` | Runtime | `fileExists()`, `fileNotOpened()`, `shortWrite()`, `documentNotFinished()`, `flushFailed()`, `rowNotWritten()`, `headerNotRead()` |

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | DF 5100–5199 |

## Compatibility

The 135 public types tagged `@api` are covered: within 8.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.6 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`); nothing
is in `require-dev`.

```bash
composer install   # the runtime dependencies
kcode init         # the toolchain pinned in devkit.php, into .kcode/
composer check     # every gate: style, static analysis, complexity, tests, mutation
composer test      # the test suites
composer mutation  # mutation testing
composer perf-cachegrind  # instruction counts of the lane dataflow-pipeline (needs Valgrind)
composer security  # Composer audit and the secret scan
composer sbom      # CycloneDX SBOM
```

## Documentation

- [SPEC-001: KaririCode\DataFlow 6.0](docs/spec/SPEC-001-dataflow.md)
- [Architecture decision records](docs/adr) (21)
- [QD-V480-COMPLIANCE: kariricode/dataflow](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/dataflow](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/dataflow 6.0.0](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\DataFlow — Competitive Analysis & Roadmap](docs/COMPETITIVE_ANALYSIS.md)
- [DataFlow documentation index](docs/README.md)

## Security

Report a vulnerability privately through
[GitHub security advisories](https://github.com/KaririCode-PHP/dataflow/security/advisories/new);
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/dataflow/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
