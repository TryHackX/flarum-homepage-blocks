<?php

namespace TryHackX\HomepageBlocks\Search;

use Carbon\Carbon;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

abstract class AbstractDateIntervalFilter implements FilterInterface
{
    use ValidateFilterTrait;

    abstract public function getFilterKey(): string;

    abstract protected function getColumn(): string;

    public static function since(string $value): ?Carbon
    {
        return preg_match('/^since:(\d{9,11})$/', $value, $m) && $m[1] % 900 === 0 && $m[1] <= time() && $m[1] > time() - 172800
            ? Carbon::createFromTimestamp((int) $m[1])
            : null;
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $value = $this->asString($value);
        $date = self::since($value) ?? match ($value) {
            'today' => Carbon::today(),
            '1d' => Carbon::now()->subDay(),
            '1w' => Carbon::now()->subWeek(),
            '2w' => Carbon::now()->subWeeks(2),
            '1m' => Carbon::now()->subMonth(),
            '3m' => Carbon::now()->subMonths(3),
            '6m' => Carbon::now()->subMonths(6),
            '1y' => Carbon::now()->subYear(),
            default => null,
        };

        if ($date) {
            $state->getQuery()->where($this->getColumn(), $negate ? '<' : '>=', $date);
        }
    }
}
