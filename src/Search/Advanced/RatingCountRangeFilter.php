<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class RatingCountRangeFilter extends AbstractRangeFilter
{
    public function getFilterKey(): string
    {
        return 'ratingCountRange';
    }

    protected function id(): string
    {
        return 'rating_count';
    }

    protected function column(): string
    {
        return 'discussions.rating_count';
    }
}
