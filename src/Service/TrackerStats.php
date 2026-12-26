<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\HomepageBlocks\Cache\Store;

class TrackerStats
{
    public const CACHE_TTL_DEFAULT = 30;

    protected const P = 'tryhackx-homepage-blocks.external_stats_';
    protected const KEY = 'stats:external:';
    protected const FAIL_KEY = 'stats:external:fail:';
    protected const STALE = 3600;
    protected const REST_AFTER_FAILURE = 30;
    protected const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected Store $store,
        protected AfterResponse $after
    ) {
    }

    /**
     * @return array{external: array<string, mixed>|null, external_pending?: bool}
     */
    public function get(): array
    {
        $url = $this->url();

        if ($url === null) {
            return ['external' => null];
        }

        $fresh = $this->remembered(self::KEY, $this->cacheTtl());

        if ($fresh !== null) {
            return ['external' => $fresh];
        }

        $stale = $this->remembered(self::KEY, self::STALE);

        if ($stale !== null && $this->after->possible()) {
            $this->after->run(fn () => $this->refresh($url));

            return ['external' => $stale];
        }

        $external = $this->refresh($url) ?? $stale;

        return $external === null ? ['external' => null, 'external_pending' => true] : ['external' => $external];
    }

    public function cacheTtl(): int
    {
        return $this->seconds('cache_ttl', self::CACHE_TTL_DEFAULT, 3600);
    }

    protected function url(): ?string
    {
        $url = trim((string) $this->settings->get(self::P.'native_url'));

        return $this->settings->get(self::P.'enabled') && $url !== '' ? $url : null;
    }

    protected function seconds(string $name, int $default, int $most): int
    {
        $raw = $this->settings->get(self::P.$name);

        return max(1, min($most, $raw === null || $raw === '' ? $default : (int) $raw));
    }

    protected function key(string $key): string
    {
        return $key.substr(sha1((string) $this->url()), 0, 8);
    }

    protected function remembered(string $key, int $seconds): ?array
    {
        $read = $this->store->read($this->key($key));

        return $read !== null && $read['age'] <= $seconds ? $read['value'] : null;
    }

    protected function refresh(string $url): ?array
    {
        $most = $this->seconds('max_time', 30, 120);

        return $this->store->withLock($this->key(self::KEY), function () use ($url, $most): ?array {
            $again = $this->remembered(self::KEY, $this->cacheTtl());

            if ($again !== null || $this->remembered(self::FAIL_KEY, self::REST_AFTER_FAILURE) !== null) {
                return $again;
            }

            $stats = $this->read((string) $this->fetch($url, $most));
            $this->store->write($this->key($stats ? self::KEY : self::FAIL_KEY), $stats ?? ['at' => time()], self::STALE);

            return $stats;
        }, false, null, $most + 10);
    }

    protected function read(string $xml): ?array
    {
        $stats = $xml === '' ? false : @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);

        if (! $stats) {
            return null;
        }

        $seeds = (int) ($stats->seeds->count ?? 0);
        $peers = (int) ($stats->peers->count ?? 0);

        return [
            'torrents' => (int) ($stats->torrents->count_mutex ?? 0),
            'seeds' => $seeds,
            'leechers' => max(0, $peers - $seeds),
            'peers' => $peers,
            'completed' => (int) ($stats->completed->count ?? 0),
            'uptime' => (int) ($stats->uptime ?? 0),
        ];
    }

    protected function fetch(string $url, int $seconds): ?string
    {
        if (! preg_match('~^https?://~i', $url)) {
            return null;
        }

        $request = curl_init($url);
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_CONNECTTIMEOUT => max(2, min($seconds, 10)),
            CURLOPT_USERAGENT => 'Flarum/2.0 HomepageBlocks',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_MAXFILESIZE => self::MAX_BYTES,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static fn ($request, $total, $now): int => $now > self::MAX_BYTES ? 1 : 0,
        ]);
        $body = curl_exec($request);
        $status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);

        return is_string($body) && $status >= 200 && $status < 300 ? $body : null;
    }
}
