<?php

namespace TryHackX\HomepageBlocks\Cache;

use Flarum\Foundation\Paths;
use Psr\Log\LoggerInterface;

class FileStore implements Store
{
    private const CLEAN_ONE_WRITE_IN = 50;
    private const KEEP_SECONDS = 86400;
    private const DELETE_AT_ONCE = 500;

    private static bool $logged = false;

    private ?bool $usable = null;

    public function __construct(
        protected Paths $paths,
        protected ?LoggerInterface $logger = null
    ) {
    }

    public function read(string $key): ?array
    {
        $file = $this->fileFor($key);
        $raw = is_file($file) ? @file_get_contents($file) : false;
        $data = $raw === false ? null : json_decode($raw, true);
        if (! is_array($data)) {
            return null;
        }

        return ['value' => $data, 'age' => max(0, time() - (int) (@filemtime($file) ?: time()))];
    }

    public function write(string $key, array $value, ?int $ttl = null): void
    {
        $file = $this->fileFor($key);
        $payload = json_encode($value);
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $payload, LOCK_EX) !== false && ! @rename($tmp, $file)) {
            @file_put_contents($file, $payload, LOCK_EX);
            @unlink($tmp);
        }
        if (mt_rand(1, self::CLEAN_ONE_WRITE_IN) === 1) {
            $this->clean(sprintf('%s/%02x', $this->dir(), mt_rand(0, 255)));
            $this->clean($this->dir());
        }
    }

    public function withLock(string $key, callable $fn, bool $wait = true, mixed $fallback = null, int $seconds = 10): mixed
    {
        $fp = @fopen($this->lockFor($key), 'c');
        if ($fp === false) {
            return $wait ? $this->unavailable() : $fn();
        }
        try {
            if (! @flock($fp, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
                return $wait ? $this->unavailable() : $fallback;
            }

            return $fn();
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    public function usable(): bool
    {
        return $this->usable ??= ($fp = @fopen($this->folder('locks') . '/probe.lock', 'c')) !== false && @fclose($fp);
    }

    public function clean(string $folder): int
    {
        $deleted = 0;
        $handle = is_dir($folder) ? @opendir($folder) : false;
        if ($handle === false) {
            return 0;
        }
        while ($deleted < self::DELETE_AT_ONCE && ($entry = readdir($handle)) !== false) {
            $file = $folder . '/' . $entry;
            if (preg_match('/\.(json|tmp|json\.lock)$/', $entry) && (int) @filemtime($file) < time() - self::KEEP_SECONDS && @unlink($file)) {
                $deleted++;
            }
        }
        closedir($handle);

        return $deleted;
    }

    protected function unavailable(): never
    {
        if (! self::$logged && $this->logger) {
            self::$logged = true;
            $this->logger->warning('[tryhackx-homepage-blocks] storage/cache/tryhackx_store is not writable by the web server: the search limiter lets everybody through and nothing is sent to the tracker until it is.');
        }
        throw new StoreUnavailable('storage/cache/tryhackx_store is not writable');
    }

    protected function dir(): string
    {
        return $this->paths->storage . '/cache/tryhackx_store';
    }

    protected function folder(string $name): string
    {
        $folder = $this->dir() . '/' . $name;
        if (! is_dir($folder)) {
            @mkdir($folder, 0775, true);
        }

        return $folder;
    }

    protected function fileFor(string $key): string
    {
        $hash = sha1($key);

        return $this->folder(substr($hash, 0, 2)) . '/' . $hash . '.json';
    }

    protected function lockFor(string $key): string
    {
        $hash = sha1($key);

        return $this->folder('locks') . '/' . (str_starts_with($key, 'points:') ? 'points-' . substr($hash, 0, 2) : $hash) . '.lock';
    }
}
