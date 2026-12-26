<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

class ImdbRangeFilter extends AbstractMetaRangeFilter
{
    public function getFilterKey(): string
    {
        return 'imdbRange';
    }

    protected function id(): string
    {
        return 'imdb';
    }

    protected function column(): string
    {
        return 'imdb_rating';
    }

    protected function bounds(): array
    {
        return [0, 10];
    }
}
