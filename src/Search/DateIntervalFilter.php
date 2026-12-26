<?php

namespace TryHackX\HomepageBlocks\Search;

class DateIntervalFilter extends AbstractDateIntervalFilter
{
    public function getFilterKey(): string
    {
        return 'dateInterval';
    }

    protected function getColumn(): string
    {
        return 'created_at';
    }
}
