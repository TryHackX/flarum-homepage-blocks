<?php

namespace TryHackX\HomepageBlocks\Cache;

interface Store
{
    /**
     * @return array{value: array, age: int}|null
     */
    public function read(string $key): ?array;

    public function write(string $key, array $value, ?int $ttl = null): void;

    /**
     * @template T
     * @param  callable():T $fn
     * @return T|mixed
     * @throws StoreUnavailable when $wait is true and the lock cannot be taken
     */
    public function withLock(string $key, callable $fn, bool $wait = true, mixed $fallback = null, int $seconds = 10): mixed;

    public function usable(): bool;
}
