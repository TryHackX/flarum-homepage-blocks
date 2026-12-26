<?php

namespace TryHackX\HomepageBlocks\Http;

use Flarum\Settings\SettingsRepositoryInterface;
use Psr\Log\LoggerInterface;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\Concerns\KeepsTrackerPace;
use TryHackX\HomepageBlocks\Http\Concerns\ReadsTrackerSettings;
use TryHackX\HomepageBlocks\Service\DescriptionPayload;

class TrackerWhitelistClient
{
    use KeepsTrackerPace;
    use ReadsTrackerSettings;

    public const S = 'tryhackx-homepage-blocks';
    public const KEY_ID_RE = '/^[a-f0-9]{16}$/i';
    public const SECRET_RE = '/^[a-f0-9]{64}$/i';
    public const TOKEN_RE = '/^([a-f0-9]{16})\.([a-f0-9]{64})$/i';
    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    public const DESCRIBE_TIMEOUT = 20;
    public const PACE_CALLS = 40;
    public const PACE_WINDOW = 60;
    public const LIMITS_FRESH = 21600;
    private const DESCRIBE_OFF_SECONDS = 600;
    private const BACKOFF_KEY = 'whitelist:backoff';
    private const LAST_ERROR_KEY = 'whitelist:last_error';
    private const DESCRIBE_OFF_KEY = 'whitelist:describe_off';
    private const LIMITS_KEY = 'whitelist:limits';
    private const PACE_KEY = 'whitelist:pace';
    private const MAX_RESPONSE_BYTES = 262144;

    private ?string $resolvedBase = null;

    private bool $notedEmptyHosts = false;

    private ?float $deadline = null;

    public function __construct(
        private SettingsRepositoryInterface $settings,
        private LoggerInterface $logger,
        private Store $store,
    ) {
    }

    public function workUntil(?float $deadline): void
    {
        $this->deadline = $deadline;
    }

    public function noteEmptyTrackerHosts(): void
    {
        if ($this->notedEmptyHosts) return;
        $this->notedEmptyHosts = true;
        $this->noteError('empty_hosts');
    }

    private function resolvesPublic(string $base): bool
    {
        if ($this->resolvedBase === $base) return true;
        $host = (string) (parse_url($base, PHP_URL_HOST) ?? '');
        if ($host === '') return false;
        if (!filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = @gethostbynamel($host) ?: [];
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_NO_PRIV_RANGE)) return false;
            }
        }
        $this->resolvedBase = $base;
        return true;
    }

    public static function consentEchoed(array $json, bool $sent): bool
    {
        if (array_key_exists('copy_images', $json) && is_bool($json['copy_images'])) return $json['copy_images'] === $sent;
        $images = $json['images'] ?? null;
        if ($images === 'copy') return $sent;
        if ($images === 'no_consent') return !$sent;
        return true;
    }

    public function submit(array $items, string $source = 'forum', ?int $timeout = null): array
    {
        if (!$items) return ['ok' => true, 'status' => 0, 'json' => ['results' => [], 'summary' => ['added' => 0, 'exists' => 0, 'banned' => 0, 'invalid' => 0]], 'error' => null, 'elapsed_ms' => 0];
        return $this->request('POST', 'v1/whitelist/submit', ['items' => array_values($items), 'source' => $source, 'copy_images' => $this->copyImages()], $timeout ?? $this->timeoutSeconds());
    }

    public function describe(array $topics, int $maxChars, ?int $timeout = null): array
    {
        if (!$topics) return ['ok' => true, 'status' => 0, 'json' => ['results' => [], 'summary' => []], 'error' => null, 'elapsed_ms' => 0];
        if ($this->describePaused()) return ['ok' => false, 'status' => 0, 'json' => null, 'error' => 'describe_off', 'elapsed_ms' => 0];
        $r = $this->request('POST', 'v1/whitelist/describe', DescriptionPayload::body($topics, $maxChars, $this->copyImages()), $timeout ?? self::DESCRIBE_TIMEOUT, null, ['soft' => true]);
        if ($r['ok'] && ($r['json']['ok'] ?? true) === false) {
            $r['ok'] = false;
            $r['error'] = (string) ($r['json']['error'] ?? 'describe_failed');
            if ($r['error'] === 'describe_off') $this->pauseDescribe();
        }
        if ($r['ok'] && is_array($r['json'])) $this->noteLimits($r['json'], false);
        return $r;
    }

    public function ping(?array $override = null, int $timeout = 6, ?bool $consent = null): array
    {
        $endpoint = 'v1/whitelist/ping' . ($consent === null ? '' : '&copy_images=' . ($consent ? '1' : '0'));
        $r = $this->request('GET', $endpoint, null, $timeout, $override, ['pace' => false]);
        if ($r['ok'] && is_array($r['json']) && ($r['json']['ok'] ?? true) !== false && $this->sameAsSaved($override)) {
            $this->noteLimits($r['json'], true);
        }
        return $r;
    }

    /**
     * @param array<int, string> $hashes
     */
    public function status(array $hashes): array
    {
        return $this->request('POST', 'v1/whitelist/status', ['items' => array_values($hashes)], self::DESCRIBE_TIMEOUT, null, ['soft' => true]);
    }

    public function askForRemoval(string $hash, string $reason): array
    {
        return $this->request('POST', 'v1/whitelist/removal', ['hash' => $hash, 'reason' => $reason], self::DESCRIBE_TIMEOUT, null, ['soft' => true]);
    }

    public static function throttled(array $answer): bool
    {
        return ($answer['error'] ?? null) === 'paced' || (int) ($answer['status'] ?? 0) === 429;
    }

    protected function request(string $method, string $endpoint, ?array $body, int $timeout, ?array $override = null, array $flags = []): array
    {
        $t0 = microtime(true);
        $saved = $this->sameAsSaved($override);
        $done = function (array $r) use ($t0, $saved): array {
            if ($saved && isset($r['note'])) $this->noteError($r['note']);
            if ($saved && isset($r['cooldown'])) $this->setCooldown($r['cooldown'][0], $r['cooldown'][1]);
            unset($r['note'], $r['cooldown']);
            return $r + ['ok' => false, 'status' => 0, 'json' => null, 'error' => null, 'elapsed_ms' => (int) ((microtime(true) - $t0) * 1000)];
        };
        $problem = $this->problem($override);
        if ($problem !== null) {
            return $done(['error' => $problem] + ($problem === 'missing_credentials' ? [] : ['note' => $problem]));
        }
        $base = (string) $this->apiUrl($override['api_url'] ?? null);
        [$keyId, $secret] = $this->credentials($override);
        if (!function_exists('curl_init')) return $done(['error' => 'curl_missing', 'note' => 'curl_missing']);
        if (!$this->resolvesPublic($base)) return $done(['error' => 'private_address', 'note' => 'private_address']);
        if ($this->deadline !== null) {
            $timeout = min($timeout, (int) round($this->deadline - microtime(true)));
            if ($timeout < 1) return $done(['error' => 'paced', 'retry_after' => 60]);
        }
        if (($flags['pace'] ?? true) && !$this->paceTake()) return $done(['error' => 'paced', 'retry_after' => $this->paceDelay()]);

        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $keyId . '.' . $secret, 'Expect:'];
        $answer = $this->transport($method, $base . '/api.php?endpoint=' . $endpoint, $headers, $body === null ? null : (string) json_encode($body, self::JSON_FLAGS), $timeout);
        $hard = empty($flags['soft']);
        if ($answer['raw'] === null) {
            return $done(['error' => 'transport: ' . mb_substr($answer['error'], 0, 120), 'note' => 'unreachable:' . $answer['error']] + ($hard ? ['cooldown' => [60, 'transport']] : []));
        }
        $status = $answer['status'];
        $json = json_decode(substr($answer['raw'], 0, self::MAX_RESPONSE_BYTES), true);
        $json = is_array($json) ? $json : null;
        $reason = isset($json['error']) && is_scalar($json['error']) ? ':' . $json['error'] : '';
        $failed = ['status' => $status, 'json' => $json, 'error' => 'http_' . $status . $reason];
        if ($status === 401 || $status === 403) return $done(['error' => 'forbidden', 'note' => 'auth:' . $status, 'cooldown' => [600, 'auth']] + $failed);
        if ($status === 413) return $done($failed);
        if ($status === 429) {
            $wait = self::retryAfterSeconds($answer['retry_after'] ?? (is_numeric($json['retry_after'] ?? null) ? (string) (int) $json['retry_after'] : null), 60);
            return $done(['retry_after' => $wait, 'note' => 'rate:' . $wait, 'cooldown' => [$wait, 'http_429']] + $failed);
        }
        if ($status >= 300 && $status < 400) return $done(['error' => 'redirect', 'note' => 'redirect:' . $status, 'cooldown' => [60, 'redirect']] + $failed);
        if ($status < 200 || $status >= 300) return $done(['note' => 'http:' . $status . $reason] + ($hard ? ['cooldown' => [$status >= 500 ? 60 : 30, 'http_' . $status]] : []) + $failed);
        if ($json === null) return $done(['error' => 'invalid_json', 'note' => 'not_json'] + ($hard ? ['cooldown' => [60, 'invalid_json']] : []) + $failed);
        if ($saved) {
            $this->clearCooldown();
            $this->noteSuccess();
        }
        return $done(['ok' => true, 'status' => $status, 'json' => $json]);
    }

    /**
     * @return array{raw: ?string, status: int, error: string, retry_after: ?string}
     */
    protected function transport(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $retryAfter = null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => max(1, min(5, $timeout)),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => 'Flarum/2.0 HomepageBlocks-WhitelistSync',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_MAXFILESIZE => self::MAX_RESPONSE_BYTES,
            CURLOPT_HTTPHEADER => $body === null ? $headers : [...$headers, 'Content-Type: application/json'],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$retryAfter): int {
                if (stripos($line, 'retry-after:') === 0) $retryAfter = trim(substr($line, 12));
                return strlen($line);
            },
        ] + ($body === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]));
        $raw = curl_exec($ch);

        return ['raw' => is_string($raw) ? $raw : null, 'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'error' => $raw === false ? (curl_error($ch) ?: 'transport error') : '', 'retry_after' => $retryAfter];
    }
}
