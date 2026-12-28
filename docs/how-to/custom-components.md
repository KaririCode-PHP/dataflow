# Extend DataFlow

## Custom Stage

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

## Custom FlatMap Stage (1 → N)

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

## Custom Source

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

## Custom Aggregation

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
