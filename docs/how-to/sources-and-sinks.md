# Configure sources and sinks

## Sources

| Source | Format | Memory | Notes |
|---|---|---|---|
| `ArraySource` | PHP array | O(n) | Testing, small datasets |
| `GeneratorSource` | PHP generator | O(1) | Custom lazy ingestion |
| `CsvSource` | CSV / TSV | O(1) | `fgetcsv` streaming |
| `JsonSource` | JSONL or JSON array | O(1) JSONL / O(n) array | Line-by-line or full load |
| `XmlSource` | XML file | O(1) | `XMLReader` streaming |
| `MergeSource` | N sources chained | O(1) | Exhausts in declaration order |
| `HttpSource` | Paginated REST API | O(page size) | Page-based or cursor-based |
| `CachedSource` | Wraps any source | O(n) | PSR-16 store (e.g. kariricode/cache) |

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

## Sinks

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

`Append` starts on a line of its own, also when the last line of the file has no line
feed.

Leave `escape` of `CsvDialect` empty, its default: RFC 4180 has no escape character.
With one, a text such as `"C:\"` can be a cell that ends in a backslash or the
beginning of a longer cell, and no reader can always tell.

`IgnoreIfExists` preserves an existing destination and skips writes only while
that sink is open. Closing it ends the write lifecycle, as with other save modes.

A run that resumes from a [checkpoint](execution-and-recovery.md#checkpoint--resumable-pipelines)
appends to the file in every mode. `XmlSink` cannot append, so a pipeline that writes
XML starts from the beginning after a crash.

`XmlSink` refuses a record with a character that XML excludes, such as a null byte or
a vertical tab, or a text that is not UTF-8 (`UnwritableRecordException`), and that
stops the run. When your input can hold such text, clean it in a `MapStage`.
