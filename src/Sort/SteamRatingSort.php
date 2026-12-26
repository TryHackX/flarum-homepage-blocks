<?php

namespace TryHackX\HomepageBlocks\Sort;

use Tobyz\JsonApiServer\Context;
use Flarum\Api\Sort\SortColumn;

class SteamRatingSort extends SortColumn
{

    public function apply(object $query, string $direction, Context $context): void
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        $prefix = method_exists($query, 'getModel') ? $query->getModel()->getConnection()->getTablePrefix() : '';
        $query->orderByRaw(self::expression($prefix . 'discussions').' '.$direction);
    }

    public static function expression(string $table = 'discussions'): string
    {
        return "(case when {$table}.rating_count > 0 then "
             . "({$table}.rating_average / 5.0) "
             . "- (({$table}.rating_average / 5.0) - 0.5) "
             . "* power({$table}.rating_count + 1, -0.30103) "
             . 'else -1 end)';
    }
}
