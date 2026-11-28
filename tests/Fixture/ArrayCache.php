<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Tests\Fixture;

use Psr\SimpleCache\CacheInterface;

/** In-memory PSR-16 cache; TTLs are accepted and ignored. */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $store = [];

    #[\Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->store) ? $this->store[$key] : $default;
    }

    #[\Override]
    public function set(string $key, mixed $value, int|\DateInterval|null $ttl = null): bool
    {
        $this->store[$key] = $value;

        return true;
    }

    #[\Override]
    public function delete(string $key): bool
    {
        unset($this->store[$key]);

        return true;
    }

    #[\Override]
    public function clear(): bool
    {
        $this->store = [];

        return true;
    }

    /** @return iterable<string, mixed> */
    #[\Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    #[\Override]
    public function setMultiple(iterable $values, int|\DateInterval|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string) $key, $value, $ttl);
        }

        return true;
    }

    #[\Override]
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    #[\Override]
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->store);
    }
}
