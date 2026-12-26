<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class FilmwebRangeFilter extends AbstractMetaRangeFilter
{
    public function getFilterKey(): string
    {
        return 'filmwebRange';
    }

    protected function id(): string
    {
        return 'filmweb';
    }

    protected function column(): string
    {
        return 'filmweb_rating';
    }

    protected function bounds(): array
    {
        return [0, 10];
    }
}
