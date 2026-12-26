<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class DurationRangeFilter extends AbstractMetaRangeFilter
{
    public function getFilterKey(): string
    {
        return 'durationRange';
    }

    protected function id(): string
    {
        return 'duration';
    }

    protected function column(): string
    {
        return 'duration_min';
    }

    protected function bounds(): array
    {
        return [0, 6000];
    }
}
