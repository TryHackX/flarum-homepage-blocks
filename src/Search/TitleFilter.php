<?php

namespace TryHackX\HomepageBlocks\Search;

use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

class TitleFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'title';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $value = trim($this->asString($value));

        if (LikeContains::tooShort($value)) {
            return;
        }

        LikeContains::where($state->getQuery(), 'discussions.title', $value, $negate);
    }
}
