<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class MagnetClicksRangeFilter extends AbstractMagnetClicksFilter
{
    public function getFilterKey(): string
    {
        return 'clicksRange';
    }

    protected function id(): string
    {
        return 'clicks';
    }

    protected function metric(): string
    {
        return 'sum(clicks)';
    }
}
