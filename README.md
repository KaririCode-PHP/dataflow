# KaririCode DataFlow

[![CI](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dataflow)](https://packagist.org/packages/kariricode/dataflow)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.1)

Synchronous ETL and streaming pipelines with schema coercion, dead-letter routing and checkpoints.

Import and export scripts tend to repeat the same loop: open a file, convert each
row, decide what to do with a bad one, write the rest, and start again when the
process dies half way. DataFlow turns that loop into a pipeline: a source, an
optional schema, a list of stages and a sink. Each part is an object you can test
and replace on its own.

Use it to load a customer CSV that contains broken rows, turn orders into revenue
per country, copy a paginated API to files, or split invoices into one line per item.
It needs no framework, database or running service: a pipeline runs inside your
PHP process, from a command, a job or a test.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Limits](#limits)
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

A run reads one record at a time. The schema checks it and converts its fields, each
stage keeps, changes, drops or expands it, and the sink writes it. A record that
fails follows one error policy: by default it goes to the dead letters with its
reason, and the run continues.

```text
Source → Schema → Stages → Sink
            └── rejected records → dead letters (in memory, or a sink of their own)
```

| You want to | Use | See |
| --- | --- | --- |
| Import a CSV and convert its text to numbers, booleans and dates | `CsvSource` with `PipelineSchema` | [CSV to JSON](docs/how-to/process-data.md#csv-to-json--filter-transform-validate) |
| Keep the rejected rows, with the reason, for someone to correct | `BranchSink::validInvalid()` | [Branch routing](docs/how-to/process-data.md#branch-routing--valid-vs-rejected) |
| Summarise orders by country or customer | `GroupByStage` with aggregations | [Revenue by country](docs/how-to/process-data.md#groupby-aggregation--revenue-by-country) |
| Turn one invoice into one record per item | `FlatMapStage` | [Invoices to items](docs/how-to/process-data.md#flat-expansion--invoices-to-line-items) |
| Copy a paginated API without exceeding its quota | `HttpSource` with `RateLimiterBridge` | [Paginated HTTP](docs/how-to/process-data.md#paginated-http-source-with-rate-limiting) |
| Continue a long import after a crash | `Checkpoint` with a CSV or JSON Lines sink | [Checkpoint](docs/how-to/execution-and-recovery.md#checkpoint--resumable-pipelines) |
| Read from a database or any other origin | `GeneratorSource`, or your own `Source` | [Sources](docs/how-to/sources-and-sinks.md#sources) |

**Boundaries.** DataFlow does not schedule runs, divide one run among processes or
ship a database source or sink. Your application starts the pipeline, protects the
file paths and URLs it passes, and keeps the dead letters it needs later. For jobs
in the background use
[kariricode/queue](https://github.com/KaririCode-PHP/queue), and to pass a single
value through ordered steps use
[kariricode/processor-pipeline](https://github.com/KaririCode-PHP/processor-pipeline),
which can also run here as a stage.

## Features

### Input and output

| Format | Read | Write | What to know |
| --- | --- | --- | --- |
| CSV and TSV | `CsvSource` | `CsvSink` | Row by row; the separator is configurable. A row with the wrong number of fields becomes a dead letter |
| JSON Lines | `JsonSource` | `JsonSink` | Line by line; an invalid line becomes a dead letter |
| JSON array | `JsonSource` with `arrayMode: true` | — | The whole file is decoded at once |
| XML | `XmlSource` | `XmlSink` | Element by element; cannot append to a file. A malformed document stops the run |
| JSON over HTTP | `HttpSource` | — | `GET`, one page at a time, by page number or cursor |
| PHP values | `ArraySource`, `GeneratorSource` | `ArraySink`, `NullSink` | A generator can yield from a database or an SDK |

- **Combining inputs** — `MergeSource` reads several sources one after another;
  `CachedSource` keeps the records of a slow source in any PSR-16 cache.
- **Splitting output** — `BranchSink` sends each record to the first sink whose
  condition matches, or valid and rejected records to two sinks.
- **Existing files** — `SaveMode` overwrites (the default), appends, leaves the file
  as it is or stops with an error.

The options of each are in [Sources and sinks](docs/how-to/sources-and-sinks.md).

### Records

- **Schema** — `PipelineSchema` declares integer, float, boolean, string and date
  columns, optional ones with a default and nullable ones. It converts text by
  default, `strict()` refuses to convert, and `stripUnknownFields()` drops what was
  not declared ([Schema validation](docs/how-to/stages-and-schema.md#schema-validation)).
- **Changing records** — map, select, drop and rename fields, add data from a
  callable, or expand one record into several
  ([Stages](docs/how-to/stages-and-schema.md#stages)).
- **Choosing records** — filter, validate with a callable, remove duplicates by
  field, or stop after a limit
  ([Flow control](docs/how-to/stages-and-schema.md#flow-control)).
- **Summaries and order** — group by one or more fields and compute sum, average,
  count, minimum, maximum, first, last or a list; sort by field
  ([GroupBy](docs/how-to/stages-and-schema.md#groupby--aggregate-groups-v41)).

### Execution and recovery

- **When output is flushed** — every 500 records (batch, the default), after each
  record (stream), or by count or elapsed time, whichever comes first (micro-batch)
  ([Pipeline modes](docs/how-to/execution-and-recovery.md#pipeline-modes)).
- **What a bad record does** — it goes to the dead letters (the default), is
  skipped, or stops the run. Validation stages and rule bridges carry their own
  policy, which wins over the pipeline's
  ([Error handling](docs/how-to/execution-and-recovery.md#error-handling)).
- **Retry** — off by default; a `RetryPolicy` of kariricode/contract decides whether
  a failed stage runs again for that record
  ([Retry policy](docs/how-to/execution-and-recovery.md#retry-policy)).
- **Resuming** — a checkpoint file stores the last flushed position, and the next run
  starts after it and appends to the same file. Records after that point are written again
  ([Checkpoint](docs/how-to/execution-and-recovery.md#checkpoint--resumable-pipelines)).
- **Results and observation** — each run returns its counts, throughput, retained
  dead letters and trace id. Progress callbacks and observers follow the run; an
  observer that fails does not change its outcome
  ([Lifecycle observers](docs/how-to/execution-and-recovery.md#lifecycle-observers)).

### Integrations

Each bridge is optional, and you install only the package it uses.

- **Rules and objects** — run kariricode/validator, sanitizer, transformer or
  normalizer rules on each row; turn rows into objects and back; map one object to
  another; run a processor-pipeline as a stage
  ([Data processing bridges](docs/how-to/ecosystem-integrations.md#data-processing-bridges)).
- **Logs, events and metrics** — PSR-3 logs that omit exception messages by default,
  PSR-14 events for runs and stages, and stage counters and durations
  ([Observability bridges](docs/how-to/ecosystem-integrations.md#observability-bridges)).
- **Protecting a remote service** — a circuit breaker around a stage and a rate
  limiter in front of a source
  ([Reliability bridges](docs/how-to/ecosystem-integrations.md#reliability-bridges)).
- **Container** — `DataFlowServiceProvider` registers the pipeline builder;
  kariricode/framework 6.1 finds it through `composer.json`
  ([Configuration](docs/how-to/execution-and-recovery.md#configuration)).
- **Metadata** — the `DataPipeline` and `PipelineStage` attributes name and describe a
  class for your own registry or container; DataFlow does not read them
  ([SPEC-001](docs/spec/SPEC-001-dataflow.md)).
- **Your own parts** — implement `Source`, `Stage`, `Sink`, `Aggregation` or
  `PipelineObserver` ([Custom components](docs/how-to/custom-components.md)).

## Requirements

- PHP >=8.4 and `ext-json`
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.13
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0
- `psr/log` ^3.0, `psr/event-dispatcher` ^1.0, `psr/simple-cache` ^3.0

XML requires XMLReader and DOM for input, XMLWriter for output. cURL
is recommended for HTTP sources.

## Installation

```bash
composer require kariricode/dataflow
```

## Usage

Create `example.php` in your Composer project. This pipeline accepts orders, coerces the amount to a number, keeps paid orders and returns their totals.

```php
<?php

declare(strict_types=1);

use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\DataFlow;

require_once 'vendor/autoload.php';

$sink = new ArraySink();
$result = DataFlow::pipeline()
    ->from(new ArraySource([
        ['id' => 1, 'amount' => '25.00', 'paid' => true],
        ['id' => 2, 'amount' => '10.00', 'paid' => false],
    ]))
    ->withSchema(PipelineSchema::define()
        ->column('id', SchemaType::Integer)
        ->column('amount', SchemaType::Float)
        ->column('paid', SchemaType::Boolean))
    ->pipe(new FilterStage(fn (array $order): bool => $order['paid']))
    ->pipe(new MapStage(fn (array $order): array => [
        'id' => $order['id'],
        'total' => $order['amount'],
    ]))
    ->into($sink)
    ->run();

assert($sink->payloads() === [['id' => 1, 'total' => 25.0]]);
assert($result->writtenCount === 1);
$json = json_encode($sink->payloads(), JSON_THROW_ON_ERROR);
assert($json === '[{"id":1,"total":25}]');
echo $json, PHP_EOL;
```

Run the example:

```bash
php -d zend.assertions=1 -d assert.exception=1 example.php
```

Expected output: `[{"id":1,"total":25}]`.

## Limits

**Failures**

- With the default policy a run that rejects records still ends normally. Check
  `deadLetterCount`, or use `ErrorPolicy::Fail`.
- Dead letters live in memory, 10,000 per run by default; the rest are counted and
  not kept. Send them to a sink to keep them all
  ([ADR-004](docs/adr/ADR-004-dead-letter-queue.md)).
- The error policy covers records and stages, and the retry covers stages. A source that cannot be read, or
  a sink that cannot write a record, stops the run. Output already written stays:
  there is no rollback.
- A resumed run appends to the CSV or JSON Lines file of the earlier run, so records
  after the last checkpoint can appear twice. With an `XmlSink`, a run starts from the
  beginning after a crash ([ADR-023](docs/adr/ADR-023-resumed-runs-keep-their-output.md)).
- A checkpoint needs a source that yields the same order in every run, and cannot be
  combined with GroupBy or Sort (code 5104). Delete it when you change the source or the
  stages, or replace the output file by hand. A sink of your own must keep its earlier
  output when it is opened again.
- `XmlSink` stops the run at a character that XML excludes, such as a null byte, or a
  text that is not UTF-8. Clean such input in a stage before it.

**Memory and time**

- Processing is synchronous, in one process. The micro-batch interval is checked when
  a record arrives, so an idle source delays the flush.
- Sort, JSON arrays, array sources and sinks, and `CachedSource` hold all their records
  in memory. GroupBy holds one entry per group, and `Collect` every value it
  gathers ([ADR-009](docs/adr/ADR-009-buffering-stage.md)).
- Deduplication works within one run and remembers one million keys by default; after
  that, new duplicates can pass.

**Security**

- `HttpSource` accepts any `http` or `https` host unless `HttpOptions` lists the
  allowed ones. Set the list when a URL depends on user input, or when you send a key
  in a header other than `Authorization` and `Cookie`: a redirect to another host still
  carries it ([Security policy](SECURITY.md)).
- The size of an HTTP response has no limit, and without ext-curl `timeoutSeconds`
  limits each read instead of the whole request.
- CSV formula escaping is off. Turn on `escapeFormulas` for files that people open in
  a spreadsheet.

## Errors

All failures implement `DataFlowException` and carry a stable code in the
DF 5100–5199 range ([ADR-022](docs/adr/ADR-022-one-class-per-failure.md)).

Catch one of the four interfaces to handle an area:

| Interface | Codes | Covers |
| --- | --- | --- |
| `PipelineException` | 5100–5110 | Building and running the pipeline, and a stage that stopped it |
| `StageException` | 5111–5113 | A stage, a bridge or a record that a stage refused |
| `SourceException` | 5120–5125 | Opening and reading the input |
| `SinkException` | 5130–5136 | Writing the output |

The failures an application meets most often:

| Code | Exception | When |
| --- | --- | --- |
| 5100 | `MissingSourceException` | No source configured |
| 5106 | `RecordRejectedException` | The source or the schema rejects a record under the Fail policy |
| 5110 | `StageFailedException` | A stage stops the pipeline; the cause is the previous exception |
| 5113 | `InvalidRecordException` | A record violates a stage rule |
| 5122 | `SourceFileNotFoundException` | An input file is missing |
| 5135 | `UnwritableRecordException` | A sink cannot represent a record, or no branch matches it |

With the default policy a stage failure (5111, 5113) is not thrown: its text becomes
the reason of the dead letter.

See the [complete exception catalog](docs/reference/errors.md) for every code,
exception class and named constructor.

## Conformance

This revision declares KaririCode Specification 4.11.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). The quality record of 8.2.0, the last release, is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

ARFA level 1 because file and HTTP input and output block the process
([ADR-013](docs/adr/ADR-013-spec-v433-migration.md)). [SECURITY.md](SECURITY.md) maps
the ASVS requirements to the controls.

## Compatibility

Public `@api` types and signatures follow semantic versioning throughout 8.x.
Internal and experimental APIs, error message text, performance and
cache/serialized formats are not covered.

8.2.0 makes five exceptions. The first two are for security, and the others correct
wrong results:

- `XmlSink` refuses a record with a character that XML 1.0 excludes, such as a null
  byte or a vertical tab, or with a text that is not UTF-8
  (`UnwritableRecordException`, 5135), and the run stops. 8.1.1 ended such a run with
  success, although the document could not be read or the text was cut. Remove these
  characters in a `MapStage`
  ([ADR-010](docs/adr/ADR-010-error-handling-and-dead-letter-routing.md)).
- Without ext-curl, `HttpSource` treats a redirect as it does with ext-curl. One to
  another scheme, host or port no longer gets the `Authorization` and `Cookie`
  headers. With `allowedHosts`, every redirect fails (`SourceProtocolException`,
  5125), where 8.1.1 read its body as records. Give `HttpSource` the URL that the
  redirect leads to ([ADR-024](docs/adr/ADR-024-one-rule-for-redirects.md)).
- In array mode, `JsonSource` refuses every object at the root, also an empty one and
  one with the keys 0, 1 and so on (`SourceReadFailedException`, 5121). 8.1.1 took
  those two for arrays. Write an array at the root
  ([ADR-010](docs/adr/ADR-010-error-handling-and-dead-letter-routing.md)).
- A run that goes on from a checkpoint keeps the output of the run before it:
  `CsvSink` and `JsonSink` add to the file in every `SaveMode`. When that is not
  possible, because the file is gone, shorter or at another path, or because an XML
  document cannot be continued, the run starts from the beginning, and your stages see
  the first records again. In 8.1.1 only `SaveMode::Append` kept both parts, and only
  in the same file. If you join the two parts yourself, take the new file as it is
  ([ADR-023](docs/adr/ADR-023-resumed-runs-keep-their-output.md)).
- Three failures that 8.1.1 did not report are reported now: a CSV row that fits on the
  disk only in part (`SinkIoFailedException`, 5136); `write()` after `close()` on a
  sink that left an existing file alone (`SinkNotOpenException`, 5134); and a default
  that does not have the type of its column, when `strict()` comes after `optional()`.
  A record without that field then breaks the schema, and the error policy decides what
  happens to it. Give the default the type of its column
  ([ADR-010](docs/adr/ADR-010-error-handling-and-dead-letter-routing.md),
  [ADR-006](docs/adr/ADR-006-schema-validation.md)).

They did not wait for 9.0, because until then a run could end with success although
its output was incomplete or could not be read, and a redirect could take credentials
to another host.

The 8.0 exception contract is defined in
[ADR-022](docs/adr/ADR-022-one-class-per-failure.md). See the
[migration guide](docs/how-to/upgrade.md) for changes from earlier versions.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), with the
configuration files committed at the root. Install once the release that
[ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run the
commands below.

```bash
composer install    # the runtime dependencies, from composer.lock
kcode init          # the toolchain pinned in devkit.php, into .kcode/
composer check      # style, PHPStan, Psalm, complexity, the suites, mutation
composer security   # validate, audit of both locks, secret scan
```

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate and its threshold.

## Documentation

| Guide | What you can do |
| --- | --- |
| [Process data](docs/how-to/process-data.md) | Import, transform, aggregate and route records |
| [Sources and sinks](docs/how-to/sources-and-sinks.md) | Configure file and HTTP input/output |
| [Stages and schemas](docs/how-to/stages-and-schema.md) | Transform records and validate input |
| [Execution and recovery](docs/how-to/execution-and-recovery.md) | Handle errors, checkpoints and retries |
| [Ecosystem integrations](docs/how-to/ecosystem-integrations.md) | Reuse KaririCode and PSR services |
| [Custom components](docs/how-to/custom-components.md) | Implement your own sources, stages and aggregations |
| [Upgrade DataFlow](docs/how-to/upgrade.md) | Move from an earlier major version |
| [Error reference](docs/reference/errors.md) | Find a code, its class and its rules |

Explore the complete [documentation index](docs/README.md), [architecture](docs/spec/SPEC-001-dataflow.md) and [design decisions](docs/adr).

## Security

Report vulnerabilities privately through [GitHub security advisories](https://github.com/KaririCode-PHP/dataflow/security/advisories/new). See [SECURITY.md](SECURITY.md) for controls and reporting.

## Contributing

Follow [CONTRIBUTING.md](CONTRIBUTING.md). Report bugs through [GitHub issues](https://github.com/KaririCode-PHP/dataflow/issues); pull requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
