<?php

namespace TryHackX\HomepageBlocks\Search;

use Flarum\Discussion\Search\DiscussionSearcher;
use Flarum\Extension\ExtensionManager;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterManager;
use Flarum\Search\SearchCriteria;
use Flarum\Tags\Search\HideHiddenTagsFromAllDiscussionsPage;
use Flarum\Tags\Tag;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Arr;
use TryHackX\HomepageBlocks\Meta\MediaWords;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class FacetCounter
{
    public const FILTER_KEYS = [
        'title', 'user', 'dateInterval', 'ratingInterval',
        'mediaType', 'createdRange', 'activeRange', 'viewsRange', 'ratingRange', 'ratingCountRange',
        'repliesRange', 'sizeRange', 'seasonsRange', 'episodesRange', 'yearRange', 'durationRange',
        'imdbRange', 'filmwebRange', 'hasMagnet', 'steamRange', 'ratedRange', 'clicksRange', 'clicksTopRange',
        'clickedRange', 'seedersRange', 'quality', 'mediaSource', 'videoCodec', 'mediaLanguage',
    ];

    public const CACHE_TTL = 60;

    protected const CACHEABLE = [
        'dateInterval' => ['today', '1d', '1w', '2w', '1m', '3m', '6m', '1y'],
        'ratingInterval' => ['today', '1d', '1w', '2w', '1m', '3m', '6m', '1y'],
        'mediaType' => ['movie', 'series'],
        'hasMagnet' => ['yes', 'no'],
        'quality' => MediaWords::QUALITIES,
        'mediaSource' => MediaWords::SOURCES,
        'videoCodec' => MediaWords::VIDEOS,
    ];

    /** @var array<string, int> */
    protected array $totals = [];

    public function __construct(
        protected Container $container,
        protected ConnectionInterface $db,
        protected ExtensionManager $extensions,
        protected Cache $cache
    ) {
    }

    /**
     * @param array<string, string> $filters
     * @param array<string, string|null> $picked slug picked in each tag list
     * @param array<int, string> $choices filters of MetaIndexer::CHOICES to count
     * @return array<string, array<string, mixed>>
     */
    public function count(User $actor, array $filters, array $picked, bool $mediaTypes = false, array $choices = []): array
    {
        $tags = Tag::query()->whereVisibleTo($actor)->pluck('id', 'slug')->all();
        $slugs = array_filter($picked, fn (?string $slug): bool => $slug !== null);

        if (array_diff($slugs, array_keys($tags))) {
            return array_fill_keys(array_keys($picked), ['total' => 0, 'counts' => []])
                + ($mediaTypes ? ['mediaType' => ['total' => 0, 'movie' => 0, 'series' => 0]] : [])
                + array_fill_keys($choices, ['total' => 0, 'counts' => []]) + ['total' => 0];
        }

        $compute = function () use ($actor, $filters, $picked, $slugs, $mediaTypes, $choices, $tags): array {
            $this->totals = [];
            $visibleTags = array_values($tags);
            $everything = $this->withTags($filters, ...array_values($slugs));
            $counts = [];

            foreach ($picked as $list => $slug) {
                $others = $slug === null ? $everything : $this->withTags($filters, ...array_values(array_diff_key($slugs, [$list => 1])));
                $counts[$list] = $slug === null && isset($shared) ? $shared : $this->facet($actor, $others, $visibleTags);

                if ($slug === null) {
                    $shared = $counts[$list];
                }
            }

            if ($mediaTypes) {
                $counts['mediaType'] = $this->mediaTypeFacet($actor, $everything);
            }

            foreach ($choices as $filter) {
                $counts[$filter] = $this->choiceFacet($actor, $everything, $filter);
            }

            $counts['total'] = $shared['total'] ?? $this->total($actor, $everything, $this->filteredState($actor, $everything));

            return $counts;
        };

        if (! self::isCacheable($filters)) {
            return $compute();
        }

        $key = 'tryhackx-homepage-blocks.facets.'.sha1(json_encode([$actor->id ? (int) $actor->id : 'guest', $filters, $picked, $mediaTypes, $choices], JSON_THROW_ON_ERROR));

        return $this->cache->remember($key, self::CACHE_TTL, $compute);
    }

    /**
     * @return array<string, string>
     */
    public static function normaliseFilters(mixed $raw): array
    {
        $out = [];
        if (! is_array($raw)) {
            return $out;
        }

        foreach (self::FILTER_KEYS as $key) {
            $value = $raw[$key] ?? null;
            if (is_string($value) && ($value = trim($value)) !== '' && $value !== '0') {
                $out[$key] = mb_substr($value, 0, 100);
            }
        }

        return $out;
    }

    public static function normaliseSlug(mixed $raw): ?string
    {
        if (! is_string($raw) || $raw === '' || $raw === 'all' || ! mb_check_encoding($raw, 'UTF-8') || mb_strlen($raw) > 100) {
            return null;
        }

        return $raw;
    }

    public const HEAVY_KEYS = ['steamRange', 'clicksRange', 'clicksTopRange', 'clickedRange'];

    public static function isHeavy(array $filters): bool
    {
        return self::heavyKey($filters) !== null;
    }

    public static function heavyKey(mixed $raw): ?string
    {
        if (! is_array($raw)) {
            return null;
        }
        $parts = [];
        foreach ($raw as $key => $value) {
            $negated = str_starts_with((string) $key, '-');
            $parts[$negated ? 'not' : 'is'][$negated ? substr((string) $key, 1) : $key] = $value;
        }
        $heavy = [];
        foreach ($parts as $side => $filters) {
            $filters = array_intersect_key(self::normaliseFilters($filters), array_flip(['title', 'user', ...self::HEAVY_KEYS]));
            foreach (['title', 'user'] as $key) {
                if (isset($filters[$key]) && LikeContains::tooShort($filters[$key])) {
                    unset($filters[$key]);
                }
            }
            if ($filters) {
                $heavy[$side] = array_map('mb_strtolower', $filters);
            }
        }
        ksort($heavy);

        return $heavy ? sha1(json_encode($heavy, JSON_INVALID_UTF8_SUBSTITUTE)) : null;
    }

    public static function isCacheable(array $filters): bool
    {
        foreach ($filters as $key => $value) {
            $since = in_array($key, ['dateInterval', 'ratingInterval'], true) && AbstractDateIntervalFilter::since($value) !== null;
            if (! $since && ! in_array($value, self::CACHEABLE[$key] ?? [], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{total: int, counts: array<string, int>}
     */
    protected function facet(User $actor, array $filters, array $visibleTagIds): array
    {
        $state = $this->filteredState($actor, $filters);

        $ids = (clone $state->getQuery()->toBase())->select('discussions.id');

        $counts = $this->db->table('discussion_tag')
            ->whereIn('discussion_id', $ids)
            ->whereIn('tag_id', $visibleTagIds ?: [0])
            ->groupBy('tag_id')
            ->selectRaw('tag_id, COUNT(*) as aggregate')
            ->pluck('aggregate', 'tag_id')
            ->mapWithKeys(fn ($count, $tagId) => [(string) $tagId => (int) $count])
            ->all();

        return ['total' => $this->total($actor, $filters, $state), 'counts' => $counts];
    }

    protected function total(User $actor, array $filters, DatabaseSearchState $state): int
    {
        ksort($filters);

        return $this->totals[json_encode($filters, JSON_THROW_ON_ERROR)] ??= $this->countAll($actor, $filters, $state);
    }

    protected function countAll(User $actor, array $filters, DatabaseSearchState $state): int
    {
        if (! $state->getActiveFilters() && class_exists(HideHiddenTagsFromAllDiscussionsPage::class)
            && $this->extensions->isEnabled('flarum-tags')) {
            $state = $this->filteredState($actor, $filters);
            (new HideHiddenTagsFromAllDiscussionsPage())($state, new SearchCriteria($actor, $filters));
        }

        return (int) $state->getQuery()->toBase()->getCountForPagination();
    }

    /**
     * @return array{total: int, movie: int, series: int}
     */
    protected function mediaTypeFacet(User $actor, array $filters): array
    {
        unset($filters['mediaType']);
        $count = fn (array $f) => (int) $this->filteredState($actor, $f)->getQuery()->toBase()->getCountForPagination();

        return [
            'total' => $this->total($actor, $filters, $this->filteredState($actor, $filters)),
            'movie' => $count($filters + ['mediaType' => 'movie']),
            'series' => $count($filters + ['mediaType' => 'series']),
        ];
    }

    /**
     * @return array{total: int, counts: array<string, int>}
     */
    protected function choiceFacet(User $actor, array $filters, string $filter): array
    {
        unset($filters[$filter]);
        $state = $this->filteredState($actor, $filters);
        $column = MetaIndexer::CHOICES[$filter];
        $counts = [];

        foreach ($this->db->table(MetaIndexer::TABLE)
            ->whereIn('discussion_id', (clone $state->getQuery()->toBase())->select('discussions.id'))
            ->whereNotNull($column)
            ->groupBy($column)
            ->selectRaw("$column as value, count(*) as aggregate")
            ->pluck('aggregate', 'value') as $value => $count) {
            foreach (array_filter(explode(',', (string) $value)) as $one) {
                $counts[$one] = ($counts[$one] ?? 0) + (int) $count;
            }
        }

        return ['total' => $this->total($actor, $filters, $state), 'counts' => $counts];
    }

    protected function filteredState(User $actor, array $filters): DatabaseSearchState
    {
        $state = new DatabaseSearchState($actor, false);
        $state->setQuery($this->container->make(DiscussionSearcher::class)->getQuery($actor));

        $this->filterManager()->apply($state, $filters);

        return $state;
    }

    protected function filterManager(): FilterManager
    {
        $filters = $this->container->bound('flarum.search.filters')
            ? Arr::get($this->container->make('flarum.search.filters'), DiscussionSearcher::class)
            : null;
        if (!is_array($filters) || $filters === []) {
            throw new \RuntimeException('Facet counts: no discussion filters registered under flarum.search.filters (core internals changed?)');
        }

        $fulltextClass = $this->container->bound('flarum.search.fulltext')
            ? Arr::get($this->container->make('flarum.search.fulltext'), DiscussionSearcher::class)
            : null;
        $manager = new FilterManager($fulltextClass ? $this->container->make($fulltextClass) : null);

        foreach ($filters as $filter) {
            $manager->add($this->container->make($filter));
        }

        return $manager;
    }

    protected function withTags(array $filters, ?string ...$slugs): array
    {
        $slugs = array_values(array_unique(array_filter($slugs, fn ($s) => $s !== null)));
        if ($slugs) {
            $filters['tag'] = $slugs;
        }

        return $filters;
    }
}
