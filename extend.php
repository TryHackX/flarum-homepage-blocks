<?php

use Flarum\Api\Context;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\PostResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Discussion\Discussion;
use Flarum\Discussion\Search\DiscussionSearcher;
use Flarum\Extend;
use Flarum\Post\Post;
use Flarum\Search\Database\DatabaseSearchDriver;
use Flarum\Settings\Event\Deserializing;
use Flarum\Settings\Event\Reset;
use TryHackX\HomepageBlocks\Advanced\ForumPayload;
use TryHackX\HomepageBlocks\Advanced\TagGroupsPayload;
use TryHackX\HomepageBlocks\Advanced\TagLists;
use TryHackX\HomepageBlocks\Api\Controller;
use TryHackX\HomepageBlocks\Api\FieldLengthModifier;
use TryHackX\HomepageBlocks\Api\Middleware\SearchRateLimitMiddleware;
use TryHackX\HomepageBlocks\Api\TopicData;
use TryHackX\HomepageBlocks\Console\ReindexMetaCommand;
use TryHackX\HomepageBlocks\Console\TrackerSyncCommand;
use TryHackX\HomepageBlocks\Frontend\AnnounceFeed;
use TryHackX\HomepageBlocks\Frontend\ScheduleTrackerSync;
use TryHackX\HomepageBlocks\Http\FeedController;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Listener;
use TryHackX\HomepageBlocks\Meta\MetaCorrections;
use TryHackX\HomepageBlocks\Provider\StoreProvider;
use TryHackX\HomepageBlocks\Search;
use TryHackX\HomepageBlocks\Search\Advanced;
use TryHackX\HomepageBlocks\Service\ForumMagnets;
use TryHackX\HomepageBlocks\Service\PostTrackerState;
use TryHackX\HomepageBlocks\Service\SavedViews;
use TryHackX\HomepageBlocks\Service\TrackerHealth;
use TryHackX\HomepageBlocks\Service\TrackerStats;
use TryHackX\HomepageBlocks\Sort\MetaSort;
use TryHackX\HomepageBlocks\Sort\SteamRatingSort;

$fieldLength = fn () => resolve(FieldLengthModifier::class);
$same = fn (Extend\Settings $settings, array $names, ?string $as = null) => array_reduce($names, fn (Extend\Settings $settings, string $name) => $settings->serializeToForum("tryhackx-homepage-blocks.$name", "tryhackx-homepage-blocks.$name", $as), $settings);

$default = fn (Extend\Settings $settings, mixed $value, array $names) => array_reduce($names, fn (Extend\Settings $settings, string $name) => $settings->default("tryhackx-homepage-blocks.$name", $value), $settings);

$settings = (new Extend\Settings())
    ->default('tryhackx-homepage-blocks.section1_enabled', true)
    ->default('tryhackx-homepage-blocks.section2_enabled', true)
    ->default('tryhackx-homepage-blocks.collapse_on_phone', true)
    ->default('tryhackx-homepage-blocks.phone_window', true)
    ->default('tryhackx-homepage-blocks.external_stats_refresh', TrackerStats::CACHE_TTL_DEFAULT)
    ->default('tryhackx-homepage-blocks.external_stats_cache_ttl', TrackerStats::CACHE_TTL_DEFAULT)
    ->default('tryhackx-homepage-blocks.saved_views', true)
    ->default('tryhackx-homepage-blocks.style', 'fitted')
    ->default('tryhackx-homepage-blocks.theme_mode', 'auto')
    ->default('tryhackx-homepage-blocks.adv_type_placement', 'button')
    ->default('tryhackx-homepage-blocks.ratelimit_block_reset', 'full')
    ->default('tryhackx-homepage-blocks.whitelist_audience', 'guests')
    ->default('tryhackx-homepage-blocks.meta_size_units', 'binary')
    ->default('tryhackx-homepage-blocks.meta_series_from_counts', true)
    ->default('tryhackx-homepage-blocks.meta_series_from_pattern', true)
    ->default('tryhackx-homepage-blocks.meta_seasons_from_pattern', true)
    ->default(FeedController::SETTING, false)
    ->default(ForumMagnets::SETTING, true)
    ->default(MetaCorrections::SETTING, false)
    ->default(TrackerHealth::MAIL_SETTING, true)
    ->serializeToForum('tryhackx-homepage-blocks.style', 'tryhackx-homepage-blocks.style', fn ($value) => $value === 'original' ? 'original' : 'fitted')
    ->serializeToForum('tryhackxHomepageAdv', 'tryhackx-homepage-blocks.adv_enabled', ForumPayload::class)
    ->serializeToForum('tryhackxHomepageTagGroups', TagLists::SETTING, TagGroupsPayload::class);

$settings = $default($settings, false, [
    'section1_collapsed', 'hide_hero', 'show_tag_count', 'show_only_used_tags', 'adv_enabled', 'adv_sort_size', 'adv_sort_year', 'adv_open_default',
    'stats_enabled', 'external_stats_enabled', 'ratelimit_enabled', 'title_length_enabled', 'content_length_enabled', 'whitelist_sync_enabled', 'whitelist_describe_enabled', 'whitelist_image_copy',
    'whitelist_require_tracker', 'whitelist_detect_bare_hashes', 'adv_f_type', 'adv_f_created', 'adv_f_active', 'adv_f_views', 'adv_f_rating', 'adv_f_rating_count',
    'adv_f_replies', 'adv_f_size', 'adv_f_seasons', 'adv_f_episodes', 'adv_f_year', 'adv_f_duration', 'adv_f_imdb', 'adv_f_filmweb',
    'adv_f_magnet', 'adv_f_steam', 'adv_f_rated', 'adv_f_clicks', 'adv_f_clicks_top', 'adv_f_clicked', 'adv_f_quality', 'adv_f_source', 'adv_f_video', 'adv_f_seeders',
    'adv_f_language',
]);
$settings = $default($settings, '', [
    'section1_title', 'section2_title', 'category_label', 'resolution_label', 'tag_groups', 'adv_type_label', 'meta_size_sources', 'meta_language_words',
    'tracker_message', 'tracker_sub_message', 'tracker_urls', 'stats_title', 'external_stats_native_url', 'external_stats_max_time', 'search_debounce_ms', 'ratelimit_start',
    'ratelimit_refill_amount', 'ratelimit_refill_seconds', 'ratelimit_cost_search', 'ratelimit_guest_extra', 'ratelimit_block_seconds', 'title_min_length', 'title_max_length', 'content_min_length',
    'content_max_length', 'whitelist_api_url', 'whitelist_api_key_id', 'whitelist_timeout_seconds', 'whitelist_tracker_hosts', 'meta_size_labels', 'meta_kind_labels', 'meta_series_values',
    'meta_other_values', 'meta_seasons_labels', 'meta_episodes_labels', 'meta_year_labels', 'meta_duration_labels',
]);
$settings = $same($settings, ['section1_enabled', 'section2_enabled', 'section1_collapsed', 'collapse_on_phone', 'phone_window', 'stats_enabled', 'external_stats_enabled', 'ratelimit_enabled', 'hide_hero', 'show_only_used_tags', 'show_tag_count', 'saved_views', 'feed_enabled', 'duplicates_enabled'], 'boolval');
$settings = $same($settings, ['external_stats_refresh', 'external_stats_cache_ttl', 'external_stats_max_time', 'search_debounce_ms'], 'intval');
$settings = $same($settings, ['section1_title', 'section2_title', 'tracker_message', 'tracker_sub_message', 'tracker_urls', 'stats_title', 'theme_mode', 'category_label', 'resolution_label']);

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/resources/less/forum.less')
        ->content(AnnounceFeed::class),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/resources/less/admin.less')
        ->content(ScheduleTrackerSync::class),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\ServiceProvider())
        ->register(StoreProvider::class),

    (new Extend\Routes('forum'))
        ->get('/discussions.rss', 'tryhackx-homepage-blocks.feed', FeedController::class),

    (new Extend\Routes('api'))
        ->get('/tryhackx/homepage/stats', 'tryhackx.homepage.stats', Controller\TrackerStatsController::class)
        ->post('/tryhackx/homepage/points/check', 'tryhackx.homepage.points.check', Controller\CheckPointsController::class)
        ->get('/tryhackx/homepage/facets', 'tryhackx.homepage.facets', Controller\FacetsController::class)
        ->post('/tryhackx/homepage/duplicates', 'tryhackx.homepage.duplicates', Controller\DuplicatesController::class)
        ->post('/tryhackx/homepage/topics/{id:[0-9]+}/data', 'tryhackx.homepage.topic-data', Controller\TopicDataController::class)
        ->post('/tryhackx/homepage/whitelist/test', 'tryhackx.homepage.whitelist.test', Controller\WhitelistTestController::class)
        ->post('/tryhackx/homepage/whitelist/scan', 'tryhackx.homepage.whitelist.scan', Controller\WhitelistScanController::class)
        ->post('/tryhackx/homepage/whitelist/secret', 'tryhackx.homepage.whitelist.secret', Controller\WhitelistSecretController::class)
        ->post('/tryhackx/homepage/whitelist/removal', 'tryhackx.homepage.whitelist.removal', Controller\WhitelistRemovalController::class)
        ->get('/tryhackx/homepage/whitelist/status', 'tryhackx.homepage.whitelist.status', Controller\WhitelistStatusController::class)
        ->get('/tryhackx/homepage/meta/status', 'tryhackx.homepage.meta.status', Controller\MetaIndexController::class)
        ->post('/tryhackx/homepage/meta/reindex', 'tryhackx.homepage.meta.reindex', Controller\MetaIndexController::class)
        ->get('/tryhackx/homepage/meta/preview', 'tryhackx.homepage.meta.preview', Controller\MetaIndexController::class),

    (new Extend\Middleware('api'))
        ->add(SearchRateLimitMiddleware::class),

    (new Extend\Event())
        ->listen(Deserializing::class, function (Deserializing $event): void {
            $secret = $event->settings['tryhackx-homepage-blocks.whitelist_api_secret'] ?? '';
            unset($event->settings['tryhackx-homepage-blocks.whitelist_api_secret']);
            $event->settings['tryhackx-homepage-blocks.whitelist_api_secret_set'] = $secret ? '1' : '0';
        })
        ->listen(Reset::class, Listener\ForgetSettings::class)
        ->subscribe(Listener\SyncPostMagnetsToTracker::class)
        ->subscribe(Listener\IndexDiscussionMeta::class)
        ->subscribe(Listener\RememberMagnets::class),

    (new Extend\Console())
        ->command(ReindexMetaCommand::class)
        ->command(TrackerSyncCommand::class)
        ->schedule(TrackerSyncCommand::class, fn ($event) => $event->everyMinute()->when(fn (): bool => resolve(TrackerWhitelistClient::class)->isEnabled())),

    (new Extend\User())
        ->registerPreference(SavedViews::PREFERENCE, SavedViews::clean(...), []),

    $settings,

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addFilter(DiscussionSearcher::class, Search\DateIntervalFilter::class)
        ->addFilter(DiscussionSearcher::class, Search\TitleFilter::class)
        ->addFilter(DiscussionSearcher::class, Search\UserFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\MediaTypeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\QualityFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\SourceFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\VideoFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\LanguageFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\CreatedRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\ActiveRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\RepliesRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\SizeRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\SeasonsRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\EpisodesRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\YearRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\DurationRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\ImdbRangeFilter::class)
        ->addFilter(DiscussionSearcher::class, Advanced\FilmwebRangeFilter::class),

    (new Extend\ApiResource(DiscussionResource::class))
        ->sorts(fn () => [
            SortColumn::make('lastPostedAt')->ascendingAlias('latest_asc'),
            SortColumn::make('commentCount')->ascendingAlias('hb_replies_asc'),
            MetaSort::make('hbSize')->descendingAlias('hb_size_desc')->ascendingAlias('hb_size_asc'),
            MetaSort::make('hbYear')->descendingAlias('hb_year_desc')->ascendingAlias('hb_year_asc'),
        ])
        ->fields(fn () => [
            Schema\Arr::make('homepageData')
                ->nullable()
                ->visible(fn (Discussion $discussion, Context $context) => ! $context->listing() && resolve(MetaCorrections::class)->allows($context->getActor(), $discussion))
                ->get(fn (Discussion $discussion) => resolve(TopicData::class)->of($discussion)),
            Schema\Arr::make('homepageDuplicates')
                ->visible(fn (Discussion $discussion, Context $context) => ! $context->listing() && resolve(ForumMagnets::class)->enabled() && $context->getActor()->can('hide', $discussion))
                ->get(function (Discussion $discussion, Context $context) {
                    $magnets = resolve(ForumMagnets::class);

                    return $magnets->topicsWith($magnets->hashesOfTopic($discussion->id), $context->getActor(), $discussion->id);
                }),
        ])
        ->field('title', fn ($field) => $fieldLength()->applyTitle($field))
        ->field('content', fn ($field) => $fieldLength()->applyContent($field)),

    (new Extend\ApiResource(PostResource::class))
        ->fields(fn () => [
            Schema\Arr::make('homepageTracker')
                ->visible(fn (Post $post, Context $context) => $post->type === 'comment' && resolve(PostTrackerState::class)->seenBy($context->getActor(), $post))
                ->get(fn (Post $post) => resolve(PostTrackerState::class)->of($post)),
        ])
        ->field('content', fn ($field) => $fieldLength()->applyContent($field)),

    (new Extend\Conditional())
        ->whenExtensionEnabled('tryhackx-topic-rating', fn () => [
            (new Extend\ApiResource(DiscussionResource::class))
                ->sorts(fn () => [
                    SortColumn::make('rating_average')->descendingAlias('most_rated')->ascendingAlias('least_rated'),
                    SortColumn::make('rating_count')->descendingAlias('most_rating_count')->ascendingAlias('least_rating_count'),
                    SortColumn::make('last_rated_at')->descendingAlias('recently_rated')->ascendingAlias('oldest_rated'),
                    SteamRatingSort::make('steamRating')->descendingAlias('steamdb')->ascendingAlias('steamdb_asc'),
                ]),
            (new Extend\SearchDriver(DatabaseSearchDriver::class))
                ->addFilter(DiscussionSearcher::class, Search\RatingFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\RatingRangeFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\RatingCountRangeFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\SteamRangeFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\RatedRangeFilter::class),
            (new Extend\Settings())
                ->serializeToForum('tryhackxHomepageHasRating', 'tryhackx-homepage-blocks.has_rating', fn () => true),
        ])
        ->whenExtensionEnabled('fof-discussion-views', fn () => [
            (new Extend\Settings())
                ->serializeToForum('tryhackxHomepageHasViews', 'tryhackx-homepage-blocks.has_views', fn () => true),
            (new Extend\SearchDriver(DatabaseSearchDriver::class))
                ->addFilter(DiscussionSearcher::class, Advanced\ViewsRangeFilter::class),
        ])
        ->whenExtensionEnabled('tryhackx-magnet-link', fn () => [
            (new Extend\SearchDriver(DatabaseSearchDriver::class))
                ->addFilter(DiscussionSearcher::class, Advanced\HasMagnetFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\MagnetClicksRangeFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\MagnetTopClicksRangeFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\MagnetClickedRangeFilter::class)
                ->addFilter(DiscussionSearcher::class, Advanced\SeedersRangeFilter::class),
        ]),
];
