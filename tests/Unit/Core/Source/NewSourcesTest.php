<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Unit\Core\Source;

use KaririCode\DataFlow\Core\ImmutableRecord;
use KaririCode\DataFlow\Tests\Fixture\ArrayCache;
use KaririCode\DataFlow\Core\Source\ArraySource;
use KaririCode\DataFlow\Core\Source\CachedSource;
use KaririCode\DataFlow\Core\Source\MergeSource;
use PHPUnit\Framework\Attributes\Test;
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

    #[Test]
    public function cachedSourceRequiresAPsr16Cache(): void
    {
        $this->expectException(\TypeError::class); // the PSR-16 type refuses it since 6.0.0
        new CachedSource(new ArraySource([]), new \stdClass());
    }
}
