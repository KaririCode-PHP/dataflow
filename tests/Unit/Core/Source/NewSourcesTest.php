<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Source;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Tests\Fixture\ArrayCache;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\CachedSource;
use KaririCode\DataFlow\Core\Source\MergeSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use KaririCode\DataFlow\Exception\SourceConfigurationException;
use PHPUnit\Framework\TestCase;

final class NewSourcesTest extends TestCase
{
    // ── MergeSource ──────────────────────────────────────────────────────

    #[Test]
    public function mergeSourceCombinesTwoSources(): void
    {
        $a = new ArraySource([['v' => 1], ['v' => 2]]);
        $b = new ArraySource([['v' => 3], ['v' => 4]]);

        $merge = MergeSource::of($a, $b);
        $merge->open();

        $records = [];
        foreach ($merge->cursor() as $record) {
            $records[] = $record->payload()['v'];
        }

        $this->assertSame([1, 2, 3, 4], $records);
    }

    #[Test]
    public function mergeSourceCount(): void
    {
        $a = new ArraySource([['v' => 1], ['v' => 2]]);
        $b = new ArraySource([['v' => 3]]);

        $this->assertSame(3, MergeSource::of($a, $b)->count());
    }

    #[Test]
    public function mergeSourceName(): void
    {
        $a = new ArraySource([]);
        $b = new ArraySource([]);

        $name = MergeSource::of($a, $b)->name();
        $this->assertStringStartsWith('merge:', $name);
    }

    #[Test]
    public function mergeWithUncountableSourceDoesNotInventATotal(): void
    {
        $unknown = new GeneratorSource(static fn(): array => ['data']);
        $merge = MergeSource::of(new ArraySource(['first']), $unknown);
        self::assertNull($merge->count());
        $merge->open();
        self::assertCount(2, iterator_to_array($merge->cursor(), false));
        $merge->close();
    }

    #[Test]
    public function mergeSourceEmptyProducesNoRecords(): void
    {
        $merge = MergeSource::of(new ArraySource([]), new ArraySource([]));
        $merge->open();

        $count = 0;
        foreach ($merge->cursor() as $r) {
            ++$count;
        }

        $this->assertSame(0, $count);
    }

    // ── CachedSource ─────────────────────────────────────────────────────

    private function makeCache(): ArrayCache
    {
        return new ArrayCache();
    }

    #[Test]
    public function cachedSourceReadsFromInnerOnFirstCall(): void
    {
        $inner  = new ArraySource([['v' => 1], ['v' => 2]]);
        $cache  = $this->makeCache();
        $source = new CachedSource($inner, $cache);

        $source->open();
        $values = [];
        foreach ($source->cursor() as $r) {
            $values[] = $r->payload()['v'];
        }

        $this->assertSame([1, 2], $values);
    }

    #[Test]
    public function cachedSourceServesCacheOnSecondCall(): void
    {
        $inner  = new ArraySource([['v' => 10], ['v' => 20]]);
        $cache  = $this->makeCache();
        $source = new CachedSource($inner, $cache, ttl: 60, cacheKey: 'test:key');

        // First run — populates cache
        $source->open();
        foreach ($source->cursor() as $r) {
        }

        // Swap inner source with empty source to prove cache is used
        $source2 = new CachedSource(new ArraySource([]), $cache, ttl: 60, cacheKey: 'test:key');
        $source2->open();

        $values = [];
        foreach ($source2->cursor() as $r) {
            $values[] = $r->payload()['v'];
        }

        $this->assertSame([10, 20], $values);
    }

    #[Test]
    public function cachedSourceInvalidate(): void
    {
        $inner  = new ArraySource([['v' => 1]]);
        $cache  = $this->makeCache();
        $source = new CachedSource($inner, $cache, cacheKey: 'inv:test');

        $source->open();
        foreach ($source->cursor() as $r) {
        }

        $source->invalidate();
        $this->assertFalse($cache->has('inv:test'));
    }

    public static function malformedCacheValues(): iterable
    {
        yield 'scalar entry list' => ['broken'];
        yield 'invalid entry' => [[false]];
        yield 'missing payload' => [[['index' => 0, 'tags' => [], 'reason' => null]]];
        yield 'invalid index' => [[['index' => '0', 'payload' => 'old', 'tags' => [], 'reason' => null]]];
        yield 'invalid tags' => [[['index' => 0, 'payload' => 'old', 'tags' => [3], 'reason' => null]]];
        yield 'invalid reason' => [[['index' => 0, 'payload' => 'old', 'tags' => [], 'reason' => 3]]];
    }

    #[DataProvider('malformedCacheValues')]
    #[Test]
    public function malformedCacheIsReplacedByFreshSourceData(mixed $malformed): void
    {
        $cache = $this->makeCache();
        $cache->set('fallback', $malformed);
        $source = new CachedSource(new ArraySource(['fresh']), $cache, cacheKey: 'fallback');
        self::assertSame('fallback', $source->cacheKey());
        self::assertSame(1, $source->count());
        $source->open();
        $records = iterator_to_array($source->cursor(), false);
        $source->close();
        self::assertCount(1, $records);
        self::assertSame('fresh', $records[0]->payload());
        self::assertSame('fresh', $cache->get('fallback')[0]['payload']);
    }

    #[Test]
    public function zeroCacheTtlIsRejected(): void
    {
        $this->expectException(SourceConfigurationException::class);
        new CachedSource(new ArraySource([]), $this->makeCache(), ttl: 0);
    }

    #[Test]
    public function cachedSourceRequiresAPsr16Cache(): void
    {
        $this->expectException(\TypeError::class); // the PSR-16 type refuses it since 6.0.0
        new CachedSource(new ArraySource([]), new \stdClass());
    }
}
