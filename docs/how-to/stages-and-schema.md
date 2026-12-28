# Transform and validate records

## Stages

### Field transformation (V4.1)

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

### FlatMap — expand one record to N (V4.1)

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

### GroupBy — aggregate groups (V4.1)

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
    fields:       ['department', 'quarter'],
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

### Flow control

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

### Classic stages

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

## Schema validation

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
