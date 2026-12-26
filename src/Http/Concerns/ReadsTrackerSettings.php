<?php

namespace TryHackX\HomepageBlocks\Http\Concerns;

use TryHackX\HomepageBlocks\Service\MagnetExtractor;

trait ReadsTrackerSettings
{
    public static function truthy(mixed $v): bool
    {
        return $v === true || $v === '1' || $v === 1 || $v === 'true';
    }

    protected function flag(string $name): bool
    {
        return self::truthy($this->settings->get(self::S.".$name"));
    }

    public function isEnabled(): bool
    {
        return $this->flag('whitelist_sync_enabled');
    }

    public function isConfigured(): bool
    {
        return $this->problem() === null;
    }

    public function problem(?array $override = null): ?string
    {
        $url = self::urlProblem(trim((string) ($override['api_url'] ?? $this->settings->get(self::S . '.whitelist_api_url'))));
        if ($url !== null) return $url;
        $credentials = $this->credentials($override);
        return is_array($credentials) ? null : $credentials;
    }

    public function timeoutSeconds(): int
    {
        $raw = $this->settings->get(self::S . '.whitelist_timeout_seconds');
        $t = ($raw === null || $raw === '') ? 3 : (int) $raw;
        return max(1, min(10, $t));
    }

    public function detectBareHashes(): bool
    {
        return $this->flag('whitelist_detect_bare_hashes');
    }

    public function describeEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('whitelist_describe_enabled');
    }

    public function audience(): string
    {
        return $this->settings->get(self::S . '.whitelist_audience') === 'members' ? 'members' : 'guests';
    }

    public function copyImages(): bool
    {
        return $this->isEnabled() && $this->flag('whitelist_image_copy');
    }

    public function requireTracker(): bool
    {
        return $this->flag('whitelist_require_tracker');
    }

    public function trackerHosts(): array
    {
        return MagnetExtractor::parseHostList((string) $this->settings->get(self::S . '.whitelist_tracker_hosts'));
    }

    public function apiUrl(?string $override = null): ?string
    {
        $url = trim((string) ($override ?? $this->settings->get(self::S . '.whitelist_api_url')));
        return self::validateUrl($url);
    }

    public static function validateUrl(string $url): ?string
    {
        return self::urlProblem($url) === null ? rtrim($url, '/') : null;
    }

    public static function urlProblem(string $url): ?string
    {
        $host = self::hostOf($url);
        if ($host === null) return 'invalid_url';
        if (stripos($url, 'https://') === 0 || $host === 'localhost') return null;
        $public = !filter_var($host, FILTER_VALIDATE_IP) || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_NO_PRIV_RANGE);
        return $public ? 'insecure_url' : null;
    }

    public static function hostOf(string $url): ?string
    {
        if (!preg_match('#^https?://#i', $url)) return null;
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) && $host !== '' ? strtolower(trim($host, '[]')) : null;
    }

    private function credentials(?array $override): array|string
    {
        $keyId = trim((string) ($override['api_key_id'] ?? $this->settings->get(self::S . '.whitelist_api_key_id')));
        [$stored, $bound] = explode('@', trim((string) $this->settings->get(self::S . '.whitelist_api_secret')), 2) + [1 => null];
        $secret = trim((string) ($override['api_secret'] ?? $stored));
        if (preg_match(self::TOKEN_RE, $secret, $m)) {
            $keyId = $m[1];
            $secret = $m[2];
        }
        if ($keyId === '' || $secret === '') return 'missing_credentials';
        if (!isset($override['api_secret']) && $bound !== null && $bound !== self::hostOf((string) $this->apiUrl($override['api_url'] ?? null))) return 'secret_for_other_host';
        if (!preg_match(self::KEY_ID_RE, $keyId) || !preg_match(self::SECRET_RE, $secret)) return 'invalid_credentials';
        return [strtolower($keyId), strtolower($secret)];
    }

    public function sameAsSaved(?array $override): bool
    {
        return !$override || [$this->apiUrl($override['api_url'] ?? null), $this->credentials($override)] === [$this->apiUrl(), $this->credentials(null)];
    }
}
