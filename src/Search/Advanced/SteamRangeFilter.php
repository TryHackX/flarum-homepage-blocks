<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Sort\SteamRatingSort;

class SteamRangeFilter extends AbstractRangeFilter
{
    public function getFilterKey(): string
    {
        return 'steamRange';
    }

    protected function id(): string
    {
        return 'steam';
    }

    protected function column(): string
    {
        return 'discussions.rating_average';
    }

    protected function bounds(): array
    {
        return [0, 100];
    }

    protected function apply(Builder $query, mixed $prepared): void
    {
        $query->where('discussions.rating_count', '>', 0);
        $score = SteamRatingSort::expression($query->getModel()->getConnection()->getTablePrefix() . 'discussions');
        if ($prepared->min !== null) {
            $query->whereRaw($score . ' >= ' . sprintf('%.6F', $prepared->min / 100));
        }
        if ($prepared->max !== null) {
            $query->whereRaw($score . ' <= ' . sprintf('%.6F', $prepared->max / 100));
        }
    }
}
