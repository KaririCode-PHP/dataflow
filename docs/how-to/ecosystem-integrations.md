# Integrate ecosystem components

Resilience bridges are typed on `kariricode/contract` ports
(`RateLimiter`, `CircuitBreaker`, `RetryPolicy`); logging, events and caching
on PSR-3, PSR-14 and PSR-16. The rule-engine bridges and the meter are
duck-typed (`method_exists()` checked in the constructor), so no sibling
package is required: install only what you use.

## Data processing bridges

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
> // illustrative — application-provided mapper, normalizer and builder
> use KaririCode\DataFlow\Integration\MapperBridge;
> use KaririCode\DataFlow\Integration\ObjectNormalizerBridge;
>
> ->pipe(ObjectNormalizerBridge::hydrate($normalizer, CustomerRow::class)) // array → object
> ->pipe(new MapperBridge($mapper, Customer::class))                       // object → object
> ->pipe(ObjectNormalizerBridge::extract($normalizer))                     // object → array
> ```

## Observability bridges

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

## Reliability bridges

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

## Bridge stacking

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
