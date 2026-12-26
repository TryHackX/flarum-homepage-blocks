<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class ViewsRangeFilter extends AbstractRangeFilter
{
    public function getFilterKey(): string
    {
        return 'viewsRange';
    }

    protected function id(): string
    {
        return 'views';
    }

    protected function column(): string
    {
        return 'discussions.view_count';
    }
}
