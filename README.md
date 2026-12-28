# KaririCode DataFlow

[![CI](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dataflow)](https://packagist.org/packages/kariricode/dataflow)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Synchronous ETL and streaming pipelines with schema coercion, dead-letter routing and checkpoints.

## Contents

- [Overview](#overview)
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

Read data from a source, validate and transform each record, then write the result to a sink. Compose reusable stages without coupling business rules to file formats or infrastructure.

```text
Source → Schema → Stages → Sink
            └── rejected records → Dead-letter routing
```

- Read and write CSV, JSON and XML; ingest paginated HTTP responses.
- Filter, map, expand, aggregate and route records.
- Validate schemas, control errors, resume from checkpoints and observe runs.

DataFlow runs independently of the KaririCode Framework and integrates with its ecosystem through optional adapters.

## Requirements

- PHP >=8.4 and `ext-json`
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.13
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.2 or ^3.0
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

- Processing is synchronous; streaming avoids retaining all records, but GroupBy and Sort buffer the dataset ([ADR-009](docs/adr/ADR-009-buffering-stage.md)).
- JSON array input and in-memory sources/sinks hold their data in memory. Use JSON Lines for streaming.
- Dead letters have bounded in-memory retention; route them to a durable sink if needed ([ADR-004](docs/adr/ADR-004-dead-letter-queue.md)).
- Configure allowed HTTP hosts explicitly for untrusted input ([Security policy](SECURITY.md)).

## Errors

All failures implement `DataFlowException` and carry a stable code in the
DF 5100–5199 range ([ADR-022](docs/adr/ADR-022-one-class-per-failure.md)).

| Code | Exception | When |
| --- | --- | --- |
| 5100 | `MissingSourceException` | No source configured |
| 5106 | `RecordRejectedException` | Source or schema rejects a record |
| 5110 | `StageFailedException` | A stage halts the pipeline |
| 5113 | `InvalidRecordException` | A record violates a stage rule |
| 5122 | `SourceFileNotFoundException` | An input file is missing |
| 5135 | `UnwritableRecordException` | A sink rejects a record |

See the [complete exception catalog](docs/reference/errors.md) for every code,
exception class and named constructor.

## Conformance

Declared in `composer.json`: Specification 4.8.1, ARFA 1.3 level 1, OWASP ASVS 5.0 level 2. See the [security mapping](SECURITY.md), [published quality record](docs/quality/QD-V480-COMPLIANCE.md) and [current candidate evidence](docs/quality/EXCEPTION-3-COMPATIBILITY.md).

## Compatibility

Public `@api` types and signatures follow semantic versioning throughout 8.x.
Internal and experimental APIs, error message text, performance and
cache/serialized formats are not covered.

The 8.0 exception contract is defined in
[ADR-022](docs/adr/ADR-022-one-class-per-failure.md). See the
[migration guide](docs/how-to/upgrade.md) for changes from earlier versions.

## Development

Use [KaririCode DevKit](https://github.com/KaririCode-PHP/devkit) (`kcode`).

```bash
composer install
kcode init
composer check
```

## Documentation

| Guide | What you can do |
| --- | --- |
| [Process data](docs/how-to/process-data.md) | Import, transform, aggregate and route records |
| [Sources and sinks](docs/how-to/sources-and-sinks.md) | Configure file and HTTP input/output |
| [Stages and schemas](docs/how-to/stages-and-schema.md) | Transform records and validate input |
| [Execution and recovery](docs/how-to/execution-and-recovery.md) | Handle errors, checkpoints and retries |
| [Ecosystem integrations](docs/how-to/ecosystem-integrations.md) | Reuse KaririCode and PSR services |
| [Custom components](docs/how-to/custom-components.md) | Implement your own sources, stages and aggregations |

Explore the complete [documentation index](docs/README.md), [architecture](docs/spec/SPEC-001-dataflow.md) and [design decisions](docs/adr).

## Security

Report vulnerabilities privately through [GitHub security advisories](https://github.com/KaririCode-PHP/dataflow/security/advisories/new). See [SECURITY.md](SECURITY.md) for controls and reporting.

## Contributing

Follow [CONTRIBUTING.md](CONTRIBUTING.md). Report bugs through [GitHub issues](https://github.com/KaririCode-PHP/dataflow/issues); pull requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
