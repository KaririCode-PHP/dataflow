<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

use KaririCode\DataFlow\Contract\Source;
use KaririCode\DataFlow\Core\DataCursor;
use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use KaririCode\DataFlow\Exception\SourceException;
use Psr\SimpleCache\CacheInterface;

/**
 * Caches the full record stream of an inner source (kariricode/cache or PSR-16).
 *
 * BEHAVIOUR
 * ---------
 * - Miss: the inner source is opened and streamed; records are buffered and
 *   stored only after the stream is fully consumed, so an early Stop or a
 *   failure never caches a partial dataset. Memory on a miss is O(N).
 * - Hit: records (index, payload, tags, dead-letter state) are replayed
 *   from the cache without opening the inner source.
 *
 * CACHE KEY ISOLATION
 * -------------------
 * The default key hashes the inner source class and its serialized
 * configuration (file path, URL template...), so two CsvSource instances
 * pointing at /tenant-a/users.csv and /tenant-b/users.csv never share an
 * entry. Sources holding closures or resources cannot be serialized; they
 * require an explicit $cacheKey (SourceException DF_5123 otherwise).
 *
 * Preconditions: a PSR-16 CacheInterface; ttl >= 1 second (DF_5123).
 *
 * Thread-safety: the cache is shared state: entries are keyed per source, and
 * concurrent runs on the same key race on writes (last writer wins).
 *
 * Side effects: on a miss, reads the inner source and stores its records in
 * the cache with the TTL; on a hit, reads only the cache.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): replays an immutable snapshot.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DataFlow\Core\Sink\ArraySink;
 * use KaririCode\DataFlow\Core\Source\ArraySource;
 * use KaririCode\DataFlow\Core\Source\CachedSource;
 * use KaririCode\DataFlow\DataFlow;
 * use Psr\SimpleCache\CacheInterface;
 *
 * $cache = new class implements CacheInterface {
 *     private array $items = [];
 *     public function get(string $key, mixed $default = null): mixed
 *     {
 *         return $this->items[$key] ?? $default;
 *     }
 *     public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
 *     {
 *         $this->items[$key] = $value;
 *         return true;
 *     }
 *     public function has(string $key): bool { return isset($this->items[$key]); }
 *     public function delete(string $key): bool { unset($this->items[$key]); return true; }
 *     public function clear(): bool { return false; }
 *     public function getMultiple(iterable $keys, mixed $default = null): iterable { return []; }
 *     public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
 *     {
 *         return false;
 *     }
 *     public function deleteMultiple(iterable $keys): bool { return false; }
 * };
 * $source = new CachedSource(new ArraySource([['code' => 'BR']]), $cache, ttl: 3600);
 * $sink = new ArraySink();
 * DataFlow::pipeline()->from($source)->into($sink)->run();
 *
 * assert($cache->has($source->cacheKey()) && $sink->payloads() === [['code' => 'BR']]);
 * ```
 *
 * References: PSR-16 Simple Cache.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 * @since 4.1.0
 *
 * @api
 */
final class CachedSource implements Source
{
    private const int DEFAULT_TTL = 300;

    private readonly string $cacheKey;
    private bool $innerOpened = false;
    private bool $hit = false;

    public function __construct(
        private readonly Source $inner,
        private readonly CacheInterface $cache,
        private readonly int    $ttl      = self::DEFAULT_TTL,
        ?string                 $cacheKey = null,
    ) {
        if ($ttl < 1) {
            throw SourceConfigurationException::ttlBelowOne($this->name());
        }

        $this->cacheKey = $cacheKey ?? $this->deriveKey();
    }

    #[\Override]
    public function open(): void
    {
        $this->hit = $this->cache->has($this->cacheKey);

        if (!$this->hit) {
            $this->openInner();
        }
    }

    #[\Override]
    public function cursor(): DataCursor
    {
        return new DataCursor($this->generate());
    }

    public function invalidate(): void
    {
        $this->cache->delete($this->cacheKey);
    }

    public function cacheKey(): string
    {
        return $this->cacheKey;
    }

    #[\Override]
    public function count(): ?int
    {
        return $this->inner->count();
    }

    #[\Override]
    public function close(): void
    {
        if ($this->innerOpened) {
            $this->innerOpened = false;
            $this->inner->close();
        }
    }

    #[\Override]
    public function name(): string
    {
        return 'cached:' . $this->inner->name();
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function generate(): \Generator
    {
        $cached = $this->hit ? $this->decode($this->cache->get($this->cacheKey)) : null;

        if ($cached !== null) {
            yield from $cached;
            return;
        }

        $this->openInner(); // miss, expired between open() and cursor(), or malformed entry
        $buffer = [];

        foreach ($this->inner->cursor() as $record) {
            $buffer[] = [
                'index'      => $record->index(),
                'payload'    => $record->payload(),
                'tags'       => $record->tags(),
                'reason'     => $record->deadLetterReason(),
            ];
            yield $record;
        }

        $this->cache->set(key: $this->cacheKey, value: $buffer, ttl: $this->ttl);
    }

    /** @return list<ImmutableRecord>|null null when the cached value is not a valid entry list */
    private function decode(mixed $entries): ?array
    {
        if (!is_array($entries)) {
            return null;
        }

        $records = [];

        foreach ($entries as $entry) {
            $record = self::decodeEntry($entry);

            if ($record === null) {
                return null;
            }

            $records[] = $record;
        }

        return $records;
    }

    private static function decodeEntry(mixed $entry): ?ImmutableRecord
    {
        if (!is_array($entry) || !array_key_exists('payload', $entry)) {
            return null;
        }

        $index  = $entry['index'] ?? null;
        $tags   = $entry['tags'] ?? null;
        $reason = $entry['reason'] ?? null;

        if (!is_int($index) || !self::isTagList($tags) || !(is_string($reason) || $reason === null)) {
            return null;
        }

        return new ImmutableRecord(index: $index, payload: $entry['payload'], tags: $tags, deadLetterReason: $reason);
    }

    /**
     * @phpstan-assert-if-true list<string> $tags
     * @psalm-assert-if-true list<string> $tags
     */
    private static function isTagList(mixed $tags): bool
    {
        return is_array($tags) && array_is_list($tags) && array_all($tags, static fn(mixed $t): bool => is_string($t));
    }

    private function openInner(): void
    {
        if (!$this->innerOpened) {
            $this->inner->open();
            $this->innerOpened = true;
        }
    }

    private function deriveKey(): string
    {
        try {
            $identity = serialize($this->inner);
        } catch (\Throwable) {
            throw SourceConfigurationException::cacheKeyNotDerivable($this->name());
        }

        return 'dataflow:source:' . hash('xxh128', $this->inner::class . "\0" . $identity);
    }
}
