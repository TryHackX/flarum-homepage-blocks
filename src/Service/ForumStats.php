<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\User\User;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Model\MagnetLink;

class ForumStats
{
    protected const KEY = 'stats:internal';
    protected const FRESH = 10;
    protected const STALE = 3600;

    public function __construct(protected Store $store, protected ExtensionManager $extensions)
    {
    }

    /**
     * @return array<string, int|float|null> null for figures of extensions that are off
     */
    public function get(): array
    {
        return $this->remembered(self::FRESH)
            ?? $this->store->withLock(self::KEY, fn (): array => $this->remembered(self::FRESH) ?? $this->refresh(), false, null)
            ?? $this->remembered(self::STALE)
            ?? $this->count();
    }

    protected function remembered(int $seconds): ?array
    {
        $read = $this->store->read(self::KEY);

        return $read !== null && $read['age'] <= $seconds ? $read['value'] : null;
    }

    protected function refresh(): array
    {
        $stats = $this->count();
        $this->store->write(self::KEY, $stats, self::STALE);

        return $stats;
    }

    protected function count(): array
    {
        $views = $this->extensions->isEnabled('fof-discussion-views');
        $ratings = $this->extensions->isEnabled('tryhackx-topic-rating');
        $magnets = $this->extensions->isEnabled('tryhackx-magnet-link');
        $columns = ['count(*) as discussions'];

        if ($views) {
            $columns[] = 'sum(view_count) as total_views';
        }

        if ($ratings) {
            $columns[] = 'sum(case when rating_count > 0 then 1 else 0 end) as rated_count';
            $columns[] = 'avg(case when rating_count > 0 then rating_average end) as avg_rating';
        }

        $row = Discussion::query()->whereNull('hidden_at')->where('is_private', false)->toBase()->selectRaw(implode(', ', $columns))->first();

        return [
            'discussions' => (int) $row->discussions,
            'users' => User::query()->count(),
            'magnets' => $magnets ? MagnetLink::query()->count() : null,
            'magnet_clicks' => $magnets ? (int) MagnetLink::query()->sum('click_count') : null,
            'total_views' => $views ? (int) $row->total_views : null,
            'rated_count' => $ratings ? (int) $row->rated_count : null,
            'avg_rating' => $ratings ? round((float) $row->avg_rating, 2) : null,
        ];
    }
}
