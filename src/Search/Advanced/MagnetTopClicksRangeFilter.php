<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class MagnetTopClicksRangeFilter extends AbstractMagnetClicksFilter
{
    public function getFilterKey(): string
    {
        return 'clicksTopRange';
    }

    protected function id(): string
    {
        return 'clicks_top';
    }

    protected function metric(): string
    {
        return 'max(clicks)';
    }
}
