<?php

namespace TryHackX\HomepageBlocks\Advanced;

use Flarum\Extension\ExtensionManager;
use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\HomepageBlocks\Meta\ExtractorConfig;

final class AdvancedSettings
{
    public const P = 'tryhackx-homepage-blocks.';

    public const FILTERS = [
        'type', 'created', 'active', 'views', 'rating', 'rating_count', 'replies',
        'size', 'seasons', 'episodes', 'year', 'duration', 'imdb', 'filmweb', 'magnet',
        'steam', 'rated', 'clicks', 'clicks_top', 'clicked', 'seeders',
        'quality', 'source', 'video', 'language',
    ];

    public const META_FILTERS = ['type', 'size', 'seasons', 'episodes', 'year', 'duration', 'imdb', 'filmweb', 'quality', 'source', 'video', 'language'];

    public const CHOICES = ['quality' => 'quality', 'source' => 'mediaSource', 'video' => 'videoCodec', 'language' => 'mediaLanguage'];

    public const REQUIRES = [
        'views' => 'fof-discussion-views',
        'rating' => 'tryhackx-topic-rating',
        'rating_count' => 'tryhackx-topic-rating',
        'steam' => 'tryhackx-topic-rating',
        'rated' => 'tryhackx-topic-rating',
        'magnet' => 'tryhackx-magnet-link',
        'clicks' => 'tryhackx-magnet-link',
        'clicks_top' => 'tryhackx-magnet-link',
        'clicked' => 'tryhackx-magnet-link',
        'seeders' => 'tryhackx-magnet-link',
    ];

    public const SEEDERS_ON_LIST = 'tryhackx-magnet-link.list_seeders';

    public const TYPE_PLACEMENTS = ['button', 'main', 'panel'];

    public function __construct(
        private SettingsRepositoryInterface $settings,
        private ExtensionManager $extensions,
    ) {
    }

    public function enabled(): bool
    {
        return $this->flag('adv_enabled');
    }

    public function filterEnabled(string $id): bool
    {
        return $this->enabled() && in_array($id, self::FILTERS, true) && $this->flag('adv_f_' . $id) && $this->available($id);
    }

    public function available(string $id): bool
    {
        $needs = self::REQUIRES[$id] ?? null;

        return ($needs === null || $this->extensions->isEnabled($needs)) && ($id !== 'seeders' || (bool) $this->settings->get(self::SEEDERS_ON_LIST));
    }

    public function sortEnabled(string $id): bool
    {
        return $this->enabled() && $this->flag('adv_sort_' . $id);
    }

    public function indexingEnabled(): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        foreach (self::META_FILTERS as $id) {
            if ($this->flag('adv_f_' . $id)) {
                return true;
            }
        }

        return $this->flag('adv_sort_size') || $this->flag('adv_sort_year');
    }

    public function binaryUnits(): bool
    {
        return $this->settings->get(self::P . 'meta_size_units') !== 'decimal';
    }

    public function forumPayload(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $filters = [];
        foreach (self::FILTERS as $id) {
            if ($this->filterEnabled($id)) {
                $filters[] = $id;
            }
        }

        return [
            'filters' => $filters,
            'typePlacement' => in_array($placement = $this->settings->get(self::P . 'adv_type_placement'), self::TYPE_PLACEMENTS, true) ? $placement : 'button',
            'typeLabel' => mb_substr(trim((string) $this->settings->get(self::P . 'adv_type_label', '')), 0, 60),
            'openDefault' => $this->flag('adv_open_default'),
            'sorts' => array_values(array_filter(['size', 'year'], fn (string $id) => $this->sortEnabled($id))),
            'languages' => $this->filterEnabled('language') ? array_keys(ExtractorConfig::fromSettings($this->settings)->languages) : [],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function choices(): array
    {
        return array_values(array_filter(self::CHOICES, fn (string $id): bool => $this->filterEnabled($id), ARRAY_FILTER_USE_KEY));
    }

    private function flag(string $key): bool
    {
        $value = $this->settings->get(self::P . $key);

        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
