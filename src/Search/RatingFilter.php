<?php

namespace TryHackX\HomepageBlocks\Search;

class RatingFilter extends AbstractDateIntervalFilter
{
    public function getFilterKey(): string
    {
        return 'ratingInterval';
    }

    protected function getColumn(): string
    {
        return 'last_rated_at';
    }
}
