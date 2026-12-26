<?php

namespace TryHackX\HomepageBlocks\Cache;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;

class CacheStore implements Store
{
    private const PREFIX = 'thxhb:';
    private const LOCK_PREFIX = 'thxhb_lock:';
    private const LOCK_WAIT = 5;
    private const DEFAULT_TTL = 86400;

    private LockProvider $locks;

    public function __construct(
        protected Repository $cache,
        protected ?LoggerInterface $logger = null
    ) {
        $this->locks = $cache->getStore();
    }

    public function read(string $key): ?array
    {
        $payload = $this->cache->get(self::PREFIX . $key);
        if (!is_array($payload) || !isset($payload['v']) || !is_array($payload['v'])) {
            return null;
        }

        $ts = (int) ($payload['t'] ?? 0);
        $age = $ts > 0 ? max(0, time() - $ts) : 0;
        return ['value' => $payload['v'], 'age' => $age];
    }

    public function write(string $key, array $value, ?int $ttl = null): void
    {
        $this->cache->put(
            self::PREFIX . $key,
            ['v' => $value, 't' => time()],
            $ttl !== null ? max(1, $ttl) : self::DEFAULT_TTL
        );
    }

    public function withLock(string $key, callable $fn, bool $wait = true, mixed $fallback = null, int $seconds = 10): mixed
    {
        $lock = $this->locks->lock(self::LOCK_PREFIX . $key, $seconds);
        if ($wait) {
            try {
                return $lock->block(self::LOCK_WAIT, $fn);
            } catch (LockTimeoutException) {
                throw new StoreUnavailable('the shared cache did not give the lock in ' . self::LOCK_WAIT . ' s');
            }
        }
        if (! $lock->get()) {
            return $fallback;
        }
        try {
            return $fn();
        } finally {
            $lock->release();
        }
    }

    public function usable(): bool
    {
        return true;
    }
}
