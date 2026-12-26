<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Flarum\Search\SearchState;
use TryHackX\MagnetLink\MagnetAccess;

class SeedersRangeFilter extends AbstractRangeFilter
{
    public function getFilterKey(): string
    {
        return 'seedersRange';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        if ($this->adv->filterEnabled($this->id()) && resolve(MagnetAccess::class)->of($state->getActor()) === MagnetAccess::OK) {
            parent::filter($state, $value, $negate);
        }
    }

    protected function id(): string
    {
        return 'seeders';
    }

    protected function column(): string
    {
        return 'discussions.magnet_seeders';
    }
}
