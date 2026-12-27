<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class TrackerSync
{
    public const BUDGET_SEC = 20.0;
    public const INLINE_BUDGET_SEC = 3.0;
    public const CONSENT_SENT = TrackerWhitelistClient::S . '.whitelist_image_copy_sent';
    public const LOCK = 'whitelist:drain';
    private const CONSENT_TRY_KEY = 'whitelist:consent_try';
    private const CONSENT_RETRY_SEC = 300;
    private const SWEEP_KEY = 'whitelist:sweep';
    private const ROWS_PER_PASS = 20;

    private static bool $deferred = false;
    private static bool $logged = false;

    public function __construct(
        private TrackerWhitelistClient $client,
        private TopicSync $topics,
        private TrackerQueue $queue,
        private SettingsRepositoryInterface $settings,
        private Store $store,
        private LoggerInterface $logger,
        private ConnectionInterface $db,
        private Cache $cache,
        private TrackerHashes $hashes,
    ) {
    }

    public function schedule(bool $inline = true): void
    {
        if (self::$deferred) return;
        $finish = static::finisher();
        if ($finish === null && $this->sapi() === 'cli') {
            if ($inline) $this->afterCommit(fn () => $this->drain());
            return;
        }
        if ($finish === null && (!$inline || $this->schedulerRuns())) return;
        self::$deferred = true;
        $this->atEnd(function () use ($finish, $inline): void {
            if ($finish !== null) {
                $finish();
                $this->drain(sweep: !$inline);
                return;
            }
            $this->client->workUntil(microtime(true) + self::INLINE_BUDGET_SEC);
            $this->drain(self::INLINE_BUDGET_SEC, rows: 1);
        });
    }

    public function worksInBackground(): bool
    {
        return static::finisher() !== null || $this->schedulerRuns();
    }

    protected function atEnd(callable $fn): void
    {
        register_shutdown_function($fn);
    }

    protected static function finisher(): ?callable
    {
        return AfterResponse::finisher();
    }

    protected function sapi(): string
    {
        return PHP_SAPI;
    }

    private function schedulerRuns(): bool
    {
        $last = $this->cache->get('flarum:schedule:last_run');
        return $last instanceof \DateTimeInterface && time() - $last->getTimestamp() < 300;
    }

    private function afterCommit(callable $fn): void
    {
        if (method_exists($this->db, 'afterCommit')) {
            try {
                $this->db->afterCommit($fn);
                return;
            } catch (\RuntimeException $e) {
            }
        }
        $fn();
    }

    public function drain(float $budget = self::BUDGET_SEC, bool $sweep = false, int $rows = PHP_INT_MAX): array
    {
        $idle = ['ran' => false, 'synced' => 0, 'retried' => 0];
        try {
            if (!$this->client->isEnabled() || !$this->client->isConfigured()) return $idle;
            if (!$this->store->usable()) return $idle;
            $r = $this->store->withLock(self::LOCK, fn () => $this->run($budget, $sweep, $rows), false, null, (int) $budget + 30);
            return is_array($r) ? $r : $idle;
        } catch (\Throwable $e) {
            $this->logOnce('whitelist queue error: ' . $e->getMessage());
            return $idle;
        }
    }

    private function run(float $budget, bool $sweep, int $limit): array
    {
        $t0 = microtime(true);
        $out = ['ran' => true, 'synced' => 0, 'retried' => 0];
        try {
            $this->hashes->lookForRemoved($t0 + $budget);
        } catch (\Throwable $e) {
            $this->logOnce('looking for removed torrents in the posts failed: ' . $e->getMessage());
        }
        if ($this->client->inCooldown()) return $out;
        $this->deliverConsent();
        if ($sweep && !$this->client->inCooldown()) {
            $this->checkStates();
            $this->sweep();
        }
        $pinged = false;
        while (!$this->client->inCooldown() && microtime(true) - $t0 < $budget && $out['synced'] + $out['retried'] < $limit) {
            $rows = $this->queue->due(min($limit, self::ROWS_PER_PASS));
            if ($rows->isEmpty()) break;
            if (!$pinged && $this->client->limitsStale()) {
                $pinged = true;
                $this->client->ping(null, 6, null);
                if ($this->client->inCooldown()) break;
            }
            foreach ($rows as $row) {
                if (microtime(true) - $t0 >= $budget || $this->client->inCooldown()) break 2;
                $result = $this->one($row);
                if ($result === 'stop') break 2;
                $out[$result === 'ok' ? 'synced' : 'retried']++;
            }
        }
        return $out;
    }

    private function one(object $row): string
    {
        try {
            $r = $this->topics->sync((int) $row->discussion_id, (string) $row->reason, $row->post_id !== null ? (int) $row->post_id : null);
        } catch (\Throwable $e) {
            $this->queue->retry($row, $e->getMessage(), true, false);
            $this->logOnce('whitelist sync error for discussion ' . $row->discussion_id . ': ' . $e->getMessage());
            return 'retry';
        }
        if ($r['ok']) {
            $this->queue->done($row);
            return 'ok';
        }
        $magnetsDone = !empty($r['magnets_done']);
        if (!empty($r['paused'])) {
            $this->queue->retry($row, null, false, $magnetsDone, null, (int) ($r['until'] ?? time() + 600));
            return 'retry';
        }
        if (!empty($r['throttled'])) {
            $this->queue->retry($row, null, false, $magnetsDone, (int) ($r['retry_after'] ?? 60));
            return 'stop';
        }
        if (isset($r['give_up']) && (int) $row->attempts + 1 >= $r['give_up']) {
            $this->queue->done($row);
            return 'ok';
        }
        $this->queue->retry($row, (string) ($r['error'] ?? 'tracker_error'), true, $magnetsDone);
        if (isset($r['give_up'])) return 'retry';
        $status = (int) ($r['status'] ?? 0);
        $this->logOnce('whitelist sync failed for discussion ' . $row->discussion_id . ': ' . ($r['error'] ?? 'unknown')
            . ($status === 403 || $status === 401 ? ' — check the API key/secret; the tracker may have banned this server IP' : ''));
        return 'retry';
    }

    private function checkStates(): void
    {
        $hashes = $this->hashes->toCheck(100);
        $answer = $hashes ? $this->client->status($hashes) : ['ok' => false];

        if ($answer['ok']) {
            $this->hashes->checked((array) ($answer['json']['results'] ?? []));
        }
    }

    private function sweep(): void
    {
        $s = $this->store->read(self::SWEEP_KEY)['value'] ?? [];
        $cursor = $s['cursor'] ?? null;
        if ($cursor === null && time() < (int) ($s['next'] ?? 0)) return;
        if ($cursor === null) $this->hashes->prune();
        if ($this->client->describePaused() || !$this->topics->refreshLimits()) return;
        $r = $this->topics->enqueueDrifted((int) $cursor);
        $this->store->write(self::SWEEP_KEY, $r['next'] !== null ? ['cursor' => $r['next']] : ['next' => time() + 86400], 2 * 86400);
    }

    public function consentWanted(): bool
    {
        return $this->client->isEnabled() && TrackerWhitelistClient::truthy($this->settings->get(TrackerWhitelistClient::S . '.whitelist_image_copy'));
    }

    public function consentConfirmed(): ?bool
    {
        $v = $this->settings->get(self::CONSENT_SENT);
        return $v === null || $v === '' ? null : TrackerWhitelistClient::truthy($v);
    }

    public function forgetConsent(): void
    {
        if ($this->consentConfirmed() !== null) $this->settings->set(self::CONSENT_SENT, '');
    }

    private function deliverConsent(): void
    {
        $wanted = $this->consentWanted();
        if ($this->consentConfirmed() === $wanted) return;
        $last = $this->store->read(self::CONSENT_TRY_KEY);
        if ($last && ($last['value']['wanted'] ?? null) === $wanted && time() - (int) ($last['value']['at'] ?? 0) < self::CONSENT_RETRY_SEC) return;
        $r = $this->client->ping(null, 6, $wanted);
        if (!$r['ok'] || !is_array($r['json'])) return;
        if (TrackerWhitelistClient::consentEchoed($r['json'], $wanted)) {
            $this->settings->set(self::CONSENT_SENT, $wanted ? '1' : '0');
        } else {
            $this->store->write(self::CONSENT_TRY_KEY, ['wanted' => $wanted, 'at' => time()], 3600);
        }
    }

    private function logOnce(string $message): void
    {
        if (self::$logged) return;
        self::$logged = true;
        try { $this->logger->warning('[tryhackx-homepage-blocks] ' . $message); } catch (\Throwable $ignored) {}
    }
}
