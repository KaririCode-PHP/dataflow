# KaririCode DataFlow

[![CI](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dataflow/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dataflow)](https://packagist.org/packages/kariricode/dataflow)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](#conformance)

Build synchronous ETL pipelines in PHP using immutable records and streaming sources.

## Contents

- Getting started: [Overview](#overview) · [Requirements](#requirements) · [Installation](#installation) · [Usage](#usage)
- Reference: [Limits](#limits) · [Errors](#errors) · [Conformance](#conformance) · [Compatibility](#compatibility) · [Documentation](#documentation)
- Project: [Development](#development) · [Security](#security) · [Contributing](#contributing) · [Changelog](#changelog) · [License](#license)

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

- PHP 8.4+ and `ext-json`.
- `kariricode/contract ^2.13` and `kariricode/exception ^2.0.2 || ^3.0`.
- PSR-3, PSR-14 and PSR-16 interfaces (installed automatically by Composer).
- XML requires XMLReader/DOM for input and XMLWriter for output; cURL is recommended for HTTP.

## Installation

```bash
composer require kariricode/dataflow
```

## Usage

Create `example.php` in your Composer project. This pipeline accepts orders, coerces the amount to a number, keeps paid orders and returns their totals.

```php
<?php

require_once 'vendor/autoload.php';

use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\ArraySink;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Stage\FilterStage;
use KaririCode\DataFlow\Core\Stage\MapStage;
use KaririCode\DataFlow\DataFlow;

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

Run `php example.php`. Expected output: `[{"id":1,"total":25}]`.

## Limits

- Processing is synchronous; streaming avoids retaining all records, but GroupBy and Sort buffer the dataset ([ADR-009](docs/adr/ADR-009-buffering-stage.md)).
- JSON array input and in-memory sources/sinks hold their data in memory. Use JSON Lines for streaming.
- Dead letters have bounded in-memory retention; route them to a durable sink if needed ([ADR-004](docs/adr/ADR-004-dead-letter-queue.md)).
- Configure allowed HTTP hosts explicitly for untrusted input ([Security policy](SECURITY.md)).

## Errors

Failures implement typed exception families and expose stable numeric codes in the DF 5100–5199 range. See the [exception catalog](docs/reference/errors.md) for source, stage, pipeline and sink failures.

## Conformance

Declared in `composer.json`: Specification 4.8.1, ARFA 1.3 level 1, OWASP ASVS 5.0 level 2. See the [security mapping](SECURITY.md), [published quality record](docs/quality/QD-V480-COMPLIANCE.md) and [current candidate evidence](docs/quality/EXCEPTION-3-COMPATIBILITY.md).

## Compatibility

Public `@api` types and signatures follow semantic versioning throughout 8.x. Internal and experimental APIs, error message text, performance and cache/serialized formats are not covered. For earlier versions, see the [migration guide](docs/how-to/upgrade.md).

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
