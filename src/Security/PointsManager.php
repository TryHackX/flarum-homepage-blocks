<?php

namespace TryHackX\HomepageBlocks\Security;

use Flarum\Settings\SettingsRepositoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Concerns\ResolvesClientIp;

class PointsManager
{
    use ResolvesClientIp;

    public const PAID_USES = 30;
    public const PAID_SECONDS = 600;
    public const PAID_KEEP = 5;
    public const REFUSALS_BEFORE_BLOCK = 5;
    public const REFUSAL_WINDOW = 60;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected Store $store
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get('tryhackx-homepage-blocks.ratelimit_enabled');
    }

    public function getBlockSeconds(): int
    {
        return max(1, (int) $this->number('ratelimit_block_seconds', 60));
    }

    public function getBlockReset(): string
    {
        return strtolower(trim((string) $this->settings->get('tryhackx-homepage-blocks.ratelimit_block_reset'))) === 'empty' ? 'empty' : 'full';
    }

    public function getCost(bool $isGuest): float
    {
        return max(0.0, $this->number('ratelimit_cost_search', 3) + ($isGuest ? $this->number('ratelimit_guest_extra', 1) : 0));
    }

    public function getStart(): float
    {
        return max(0.0, $this->number('ratelimit_start', 40));
    }

    public function getRefillSeconds(): int
    {
        return max(1, (int) $this->number('ratelimit_refill_seconds', 3));
    }

    public function getRefillAmount(): float
    {
        return max(0.0, $this->number('ratelimit_refill_amount', 1));
    }

    public function getIp(ServerRequestInterface $request): string
    {
        return $this->network($this->getClientIp($request));
    }

    /**
     * @return array{ok: bool, balance: float, retry_after?: int}
     */
    public function spend(string $ip, float $cost, ?string $search = null, bool $mayBlock = true): array
    {
        return $this->store->withLock($this->key($ip), function () use ($ip, $cost, $search, $mayBlock) {
            $state = $this->current($ip);
            $result = $this->decide($state, $cost, $search, $mayBlock);
            $this->store->write($this->key($ip), $state, max(86400, $this->getBlockSeconds() * 4));

            return $result + ['balance' => (float) $state['balance']];
        });
    }

    protected function decide(array &$state, float $cost, ?string $search, bool $mayBlock): array
    {
        $now = time();
        if ($search !== null && ($state['paid'][$search]['left'] ?? 0) > 0) {
            $state['paid'][$search]['left']--;

            return ['ok' => true];
        }
        if ($state['blocked_until'] > $now) {
            return ['ok' => false, 'retry_after' => $this->blockedFor($state['blocked_until'] - $now, $cost)];
        }
        if ($state['balance'] < $cost) {
            if ($mayBlock && $this->tooManyRefusals($state, $now)) {
                $state = ['balance' => 0.0, 'ts' => $now, 'blocked_until' => $now + $this->getBlockSeconds(), 'refused' => 0] + $state;

                return ['ok' => false, 'retry_after' => $this->blockedFor($this->getBlockSeconds(), $cost)];
            }

            return ['ok' => false, 'retry_after' => $this->waitFor($state, $cost, $now)];
        }
        if ($state['balance'] >= $this->getStart()) {
            $state['ts'] = $now;
        }
        $state['balance'] = max(0.0, $state['balance'] - $cost);
        if ($search !== null) {
            $state['paid'] = array_slice([$search => ['left' => self::PAID_USES, 'at' => $now]] + $state['paid'], 0, self::PAID_KEEP, true);
        }

        return ['ok' => true];
    }

    protected function tooManyRefusals(array &$state, int $now): bool
    {
        $state['refused'] = ($state['refused_at'] > $now - self::REFUSAL_WINDOW ? $state['refused'] : 0) + 1;
        $state['refused_at'] = $now;

        return $state['refused'] >= self::REFUSALS_BEFORE_BLOCK;
    }

    protected function blockedFor(int $seconds, float $cost): int
    {
        return $this->getBlockReset() === 'empty' ? $seconds + $this->waitFor(['balance' => 0.0, 'ts' => 0], $cost, 0) : $seconds;
    }

    protected function waitFor(array $state, float $cost, int $now): int
    {
        $amount = $this->getRefillAmount();
        if ($amount <= 0 || $cost > $this->getStart()) {
            return $this->getBlockSeconds();
        }

        return max(1, $state['ts'] + (int) ceil(($cost - $state['balance']) / $amount) * $this->getRefillSeconds() - $now);
    }

    protected function key(string $ip): string
    {
        return 'points:' . sha1($ip);
    }

    protected function current(string $ip): array
    {
        $now = time();
        $state = ($this->store->read($this->key($ip))['value'] ?? [])
            + ['balance' => $this->getStart(), 'ts' => $now, 'blocked_until' => 0, 'refused' => 0, 'refused_at' => 0, 'paid' => []];
        $state['paid'] = array_filter($state['paid'], fn ($p) => $p['at'] > $now - self::PAID_SECONDS);

        if ($state['blocked_until'] > $now) {
            return $state;
        }
        if ($state['blocked_until'] > 0) {
            $state = ['balance' => $this->getBlockReset() === 'empty' ? 0.0 : $this->getStart(), 'ts' => $state['blocked_until'], 'blocked_until' => 0] + $state;
        }

        $ticks = intdiv(max(0, $now - $state['ts']), $this->getRefillSeconds());
        $state['balance'] = min($this->getStart(), $state['balance'] + $ticks * $this->getRefillAmount());
        $state['ts'] += $ticks * $this->getRefillSeconds();

        return $state;
    }

    protected function number(string $key, float $default): float
    {
        $raw = $this->settings->get('tryhackx-homepage-blocks.' . $key);

        return is_numeric($raw) ? (float) $raw : $default;
    }
}
