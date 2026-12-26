<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class RatedRangeFilter extends AbstractDateRangeFilter
{
    public function getFilterKey(): string
    {
        return 'ratedRange';
    }

    protected function id(): string
    {
        return 'rated';
    }

    protected function column(): string
    {
        return 'discussions.last_rated_at';
    }
}
