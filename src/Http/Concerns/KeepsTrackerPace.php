<?php

namespace TryHackX\HomepageBlocks\Http\Concerns;

use TryHackX\HomepageBlocks\Service\DescriptionPayload;

trait KeepsTrackerPace
{
    public function describePaused(): bool
    {
        return $this->describePausedUntil() !== null;
    }

    public function describePausedUntil(): ?int
    {
        $r = $this->store->read(self::DESCRIBE_OFF_KEY);
        $until = (int) ($r['value']['until'] ?? 0);
        return $until > time() ? $until : null;
    }

    public function resumeDescribe(): void
    {
        try { $this->store->write(self::DESCRIBE_OFF_KEY, ['until' => 0], 5); } catch (\Throwable $e) {}
    }

    private function pauseDescribe(): void
    {
        try { $this->store->write(self::DESCRIBE_OFF_KEY, ['until' => time() + self::DESCRIBE_OFF_SECONDS], self::DESCRIBE_OFF_SECONDS + 5); } catch (\Throwable $e) {}
    }

    public function inCooldown(): bool
    {
        return $this->cooldown() !== null;
    }

    public function cooldown(): ?array
    {
        $r = $this->store->read(self::BACKOFF_KEY);
        $until = (int) ($r['value']['until'] ?? 0);
        if ($until <= time()) return null;
        return ['until' => $until, 'retry_after' => $until - time(), 'reason' => (string) ($r['value']['reason'] ?? '')];
    }

    private function setCooldown(int $seconds, string $reason): void
    {
        try {
            $this->store->write(self::BACKOFF_KEY, ['until' => time() + $seconds, 'reason' => $reason], $seconds + 5);
        } catch (\Throwable $e) {
        }
    }

    public function clearCooldown(): void
    {
        try { $this->store->write(self::BACKOFF_KEY, ['until' => 0, 'reason' => ''], 5); } catch (\Throwable $e) {}
    }

    public function paceDelay(int $calls = 1): int
    {
        $now = time();
        $log = $this->paceLog($now);
        $calls = max(1, min(self::PACE_CALLS, $calls));
        if (count($log) + $calls <= self::PACE_CALLS) return 0;
        return max(1, $log[count($log) + $calls - self::PACE_CALLS - 1] + self::PACE_WINDOW - $now);
    }

    private function paceLog(int $now): array
    {
        $r = $this->store->read(self::PACE_KEY);
        $log = array_values(array_filter((array) ($r['value']['t'] ?? []), fn ($t) => is_int($t) && $t > $now - self::PACE_WINDOW && $t <= $now));
        sort($log);
        return $log;
    }

    private function paceTake(): bool
    {
        try {
            return (bool) $this->store->withLock(self::PACE_KEY, function (): bool {
                $now = time();
                $log = $this->paceLog($now);
                if (count($log) >= self::PACE_CALLS) return false;
                $log[] = $now;
                $this->store->write(self::PACE_KEY, ['t' => $log], self::PACE_WINDOW + 5);
                return true;
            }, true, true);
        } catch (\Throwable $e) {
            return true;
        }
    }

    public function describeLimits(): array
    {
        $r = $this->store->read(self::LIMITS_KEY);
        $v = is_array($r['value'] ?? null) ? $r['value'] : [];
        return [
            'chars' => isset($v['chars']) ? (int) $v['chars'] : null,
            'bytes' => isset($v['bytes']) ? (int) $v['bytes'] : DescriptionPayload::MAX_BYTES,
            'topics' => isset($v['topics']) ? (int) $v['topics'] : DescriptionPayload::MAX_TOPICS,
            'hashes' => isset($v['hashes']) ? (int) $v['hashes'] : DescriptionPayload::MAX_HASHES,
            'withdraw' => isset($v['withdraw']) ? (bool) $v['withdraw'] : null,
            'tags' => isset($v['tags']) ? (bool) $v['tags'] : null,
            'at' => isset($v['at']) ? (int) $v['at'] : null,
        ];
    }

    public function limitsStale(): bool
    {
        $limits = $this->describeLimits();
        return $limits['at'] === null || $limits['tags'] === null || time() - $limits['at'] > self::LIMITS_FRESH;
    }

    public static function limitsFrom(array $json, bool $ping, array $current): array
    {
        $fields = $ping
            ? ['chars' => 'describe_max_chars', 'bytes' => 'describe_max_bytes', 'topics' => 'describe_max_topics', 'hashes' => 'describe_max_hashes']
            : ['bytes' => 'max_bytes', 'topics' => 'max_topics', 'hashes' => 'max_hashes'];
        $ranges = ['chars' => [1, 16000000], 'bytes' => [65536, 67108864], 'topics' => [1, 1000], 'hashes' => [1, 1000]];
        $out = array_intersect_key($current, array_flip(['chars', 'bytes', 'topics', 'hashes', 'withdraw', 'tags', 'at']));
        foreach ($fields as $key => $field) {
            if (isset($json[$field]) && is_numeric($json[$field])) {
                $out[$key] = max($ranges[$key][0], min($ranges[$key][1], (int) $json[$field]));
            }
        }
        if ($ping) {
            $out['withdraw'] = isset($json['describe_max_hashes']);
            $out['tags'] = !empty($json['describe_tags']);
            $out['at'] = time();
        } elseif (is_array($json['summary'] ?? null) && array_key_exists('withdrawn', $json['summary'])) {
            $out['withdraw'] = true;
        }
        return $out;
    }

    private function noteLimits(array $json, bool $ping): void
    {
        try {
            $r = $this->store->read(self::LIMITS_KEY);
            $current = is_array($r['value'] ?? null) ? $r['value'] : [];
            $next = self::limitsFrom($json, $ping, $current);
            if ($next !== $current) $this->store->write(self::LIMITS_KEY, $next, 7 * 86400);
        } catch (\Throwable $e) {
        }
    }

    public function lastError(): ?array
    {
        $r = $this->store->read(self::LAST_ERROR_KEY);
        return !empty($r['value']['code']) ? $r['value'] : null;
    }

    private function noteError(string $note): void
    {
        [$code, $detail] = explode(':', $note, 2) + [1 => ''];
        try { $this->store->write(self::LAST_ERROR_KEY, ['at' => time(), 'code' => $code, 'detail' => mb_substr(trim($detail), 0, 200)], 86400 * 7); } catch (\Throwable $e) {}
    }

    private function noteSuccess(): void
    {
        try { $this->store->write(self::LAST_ERROR_KEY, ['at' => time(), 'code' => ''], 86400 * 7); } catch (\Throwable $e) {}
    }

    public function forgetTracker(): void
    {
        foreach ([self::LIMITS_KEY, self::BACKOFF_KEY, self::DESCRIBE_OFF_KEY, self::LAST_ERROR_KEY] as $key) {
            try { $this->store->write($key, [], 5); } catch (\Throwable $e) {}
        }
    }

    public static function retryAfterSeconds(?string $header, int $default = 30): int
    {
        $header = trim((string) $header);
        if (preg_match('/^\d+$/', $header)) {
            $seconds = (int) $header;
        } else {
            $at = $header !== '' ? strtotime($header) : false;
            $seconds = $at !== false ? $at - time() : $default;
        }
        return max(1, min(3600, $seconds));
    }
}
