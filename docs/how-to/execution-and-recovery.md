# Run and recover pipelines

## Pipeline modes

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
    ->withProgressReporter(fn(int $processed, int $total) =>
        printf("\rProcessed: %d / %d", $processed, $total)
    )
    ->withBatchSize(500)
    ...
    ->run();
```

## Error handling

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

### Inspecting the dead-letter queue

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

// Use BranchSink::validInvalid to persist rejections separately.
```

## Resilience

### Retry policy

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

### Checkpoint — resumable pipelines

```php
// illustrative — $transform comes from your application or an earlier example
use KaririCode\DataFlow\Core\Resilience\Checkpoint;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\DataFlow;

$result = DataFlow::pipeline()
    ->from(new CsvSource('/data/users.csv'))
    ->pipe($transform)
    ->into(new JsonSink('/data/users.jsonl'))
    ->withBatchSize(1_000)
    ->withCheckpoint(new Checkpoint('user-import', storageDir: '/var/checkpoints'))
    ->run();

$result->wasResumed();      // true when a previous run crashed
$result->resumedFromIndex;  // last durably flushed source index of that run
```

The executor skips records up to the saved index, saves the last source index
after every flushed batch (atomic write + rename) and clears the checkpoint on
success. Delivery is **at-least-once**: records after the last save are
re-emitted.

A resumed run appends to the file of the earlier run, whatever the `SaveMode` of
the `CsvSink` or `JsonSink` (ADR-023). A line that a killed process left cut is
removed first. The mode applies to a run that starts from the beginning: the
default, `SaveMode::Overwrite`, then replaces the file. While
`SaveMode::IgnoreIfExists` leaves an existing file alone, no checkpoint is saved.

The checkpoint stores a position and which file it belongs to. The next run starts
from the beginning, under its `SaveMode`, when the sink writes to another path or the
file is shorter than it was. If a run stops before its first checkpoint, the next one
writes the partial file again; with `Append` it adds the rows once more. The
checkpoint knows nothing of the source and the stages: delete it when you change them,
or when you replace the file by hand.

An XML document cannot be continued, so a pipeline with an `XmlSink`, also in a
`BranchSink`, starts from the beginning after a crash and writes every sink again. To
keep the work of a long import, write JSON Lines with the checkpoint, then turn that
file into XML with a second pipeline.

A checkpoint cannot be combined with GroupBy or Sort (rejected at build time,
`DF_5104`). A sink of your own is opened with `open()` in a resumed run too, so it
must keep what it wrote before.

### Lifecycle observers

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
