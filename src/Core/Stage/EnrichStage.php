<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Stage;

use KaririCode\DataFlow\Exception\StageProcessingFailedException;
use KaririCode\DataFlow\Contract\DataRecord;
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Core\StageResult;

/**
 * Enrich record payloads by merging data from an external source.
 *
 * The enricher callable receives the current payload and returns
 * additional data to be merged. The merge strategy is configurable.
 *
 * USAGE
 * -----
 *   $stage = new EnrichStage(
 *       enricher: fn(array $p) => ['country_name' => $countryRepo->find($p['country_code'])],
 *       stageName: 'add-country-name',
 *   );
 *
 * Preconditions: the enricher returns the extra data; with mergeArrays and
 * two arrays it is merged into the payload, otherwise it replaces the
 * payload.
 *
 * Thread-safety: no mutable state of its own; reusable across runs. With a
 * RetryPolicy the callable may run again for the same record, so it should be
 * side-effect free.
 *
 * Side effects: none of its own; the callable's side effects apply.
 *
 * ARFA 1.3 P1 (Immutable State Transformation), P2 (Reactive Flow Composition).
 *
 * Example:
 *
 *    new EnrichStage(fn($p) => [...$p, 'label' => $cache->get($p['id'])])
 *
 * References: Enterprise Integration Patterns, Content Enricher.
 *
 * @see https://www.enterpriseintegrationpatterns.com/patterns/messaging/DataEnricher.html
 * @since 4.0.0
 *
 * @api
 */
final class EnrichStage implements Stage
{
    /** @var \Closure(mixed): mixed */
    private readonly \Closure $enricher;

    /** @param callable(mixed): mixed $enricher */
    public function __construct(
        callable $enricher,
        private readonly string $stageName = 'enrich',
        private readonly bool $mergeArrays = true,
    ) {
        $this->enricher = \Closure::fromCallable($enricher);
    }

    #[\Override]
    public function process(DataRecord $record): StageResult
    {
        try {
            $extra = ($this->enricher)($record->payload());
        } catch (\Throwable $e) {
            throw StageProcessingFailedException::onRecord(stageName: $this->stageName, recordIndex: $record->index(), cause: $e);
        }

        $payload    = $record->payload();
        $newPayload = $this->mergeArrays && is_array($payload) && is_array($extra)
            ? array_merge($payload, $extra)
            : $extra;

        return StageResult::continue($record->withPayload($newPayload));
    }

    #[\Override]
    public function name(): string
    {
        return $this->stageName;
    }
}
