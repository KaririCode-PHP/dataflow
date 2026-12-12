# ADR-002: Generator-Backed Streaming for O(1) Memory

**Status:** Accepted  
**Date:** 2025-11-01  
**Authors:** Walmir Silva <walmir.silva@kariricode.org>  
**Component:** KaririCode\DataFlow V4.0

---

## Context

A data pipeline that loads all source records into a PHP array before processing requires memory proportional to the dataset size. A 10 GB CSV file would require >10 GB of RAM, making the library unusable for ETL workloads.

### Forces

1. **PHP memory model:** PHP arrays copy-on-write; for read-only iteration, memory is ~200 bytes per array element overhead.
2. **Generator semantics:** PHP generators yield one value at a time, suspending execution at each `yield`. Memory is O(1) regardless of dataset size.
3. **Rewindability:** PHP generators are single-pass; rewinding requires re-executing the generator factory.
4. **Composition:** `DataCursor` must be composable with `Source` adapters that wrap different I/O backends.

---

## Decision

`DataCursor` wraps a `\Generator` and implements `\Iterator`. Sources produce cursors by returning `new DataCursor($generatorFactory())` from their `cursor()` method. The generator factory is called on each `cursor()` invocation, providing rewind semantics.

```php
final class DataCursor implements \Iterator
{
    public function __construct(
        private readonly \Generator $generator,
    ) {
        $this->advance();
    }
    // ...
}
```

`CsvSource` implements streaming via `fgetcsv()` inside a generator; it never loads the full file:

```php
use KaririCode\DataFlow\Core\DataCursor;

return new DataCursor((function () use ($path): \Generator {
    $handle = fopen($path, 'r');
    // yields one array per line
    while (($row = fgetcsv($handle)) !== false) {
        yield $row;
    }
    fclose($handle);
})());
```

---

## Alternatives Considered

### Fibers (PHP 8.1+)
Fibers enable cooperative multitasking but add synchronisation complexity. For single-threaded ETL, generators are simpler and equally efficient. Rejected for V4.0; revisit for AsyncDataFlow in V5.0.

### SPL iterators
`SplFileObject` implements `Iterator` for CSV. However, it cannot be easily wrapped for arbitrary backends (database result sets, HTTP responses). Rejected.

### ReactPHP streams
Requires the ReactPHP event loop; incompatible with synchronous PHP-FPM deployment. Rejected.

---

## Consequences

**Positive**
- 1 GB CSV file processes in <2 MB peak memory
- Generator composition: database queries, API pagination, file I/O all use the same `DataCursor` interface
- `GeneratorSource` allows users to bring arbitrary data sources with a 3-line generator function

**Negative**
- Single-pass: to re-process the same source, re-open and call `cursor()` again
- Progress reporting (% complete) is unavailable unless the source implements `count()`

---

## References

- ARFA 1.3 §P2: Reactive Flow Composition
- PHP Generator documentation: https://www.php.net/manual/en/language.generators.overview.php

## Amendment 4.2.0 (2026-09-29)

Runtime verification (PHP 8.4.23) confirmed constant peak memory for CSV
streaming (4 MiB for 50 k and 400 k rows, `bench/run.php`). JSON *array*
mode is the documented exception (O(file size)). Malformed rows are emitted
as poison records (ADR-010) instead of being truncated or padded.
