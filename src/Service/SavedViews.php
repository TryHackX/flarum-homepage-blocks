<?php

namespace TryHackX\HomepageBlocks\Service;

use TryHackX\HomepageBlocks\Search\FacetCounter;

final class SavedViews
{
    public const PREFERENCE = 'tryhackxHomepageViews';
    public const MOST = 10;

    /**
     * @return array<int, array{name: string, query: string}>
     */
    public static function clean(mixed $value): array
    {
        $views = [];

        foreach (is_array($value) ? $value : [] as $view) {
            $name = is_array($view) && is_string($view['name'] ?? null) ? mb_substr(trim($view['name']), 0, 60) : '';

            if ($name !== '' && count($views) < self::MOST) {
                $views[] = ['name' => $name, 'query' => self::query(is_string($view['query'] ?? null) ? $view['query'] : '')];
            }
        }

        return $views;
    }

    public static function query(string $raw): string
    {
        parse_str(mb_substr($raw, 0, 2000), $given);
        $filter = FacetCounter::normaliseFilters($given['filter'] ?? null);
        $tags = array_filter((array) ($given['filter']['tag'] ?? []), fn (mixed $slug): bool => FacetCounter::normaliseSlug($slug) !== null);

        if ($tags) {
            $filter['tag'] = array_slice(array_values($tags), 0, 10);
        }

        $sort = is_string($given['sort'] ?? null) && preg_match('/^[a-z0-9_]{1,40}$/', $given['sort']) ? ['sort' => $given['sort']] : [];

        return http_build_query(($filter ? ['filter' => $filter] : []) + $sort);
    }
}
