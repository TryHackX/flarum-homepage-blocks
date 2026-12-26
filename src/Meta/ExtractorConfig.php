<?php

namespace TryHackX\HomepageBlocks\Meta;

use Flarum\Settings\SettingsRepositoryInterface;

final class ExtractorConfig
{
    public const SIZE_SOURCES = ['magnet', 'post', 'title'];

    public const DEFAULTS = [
        'size_sources' => 'magnet,post,title',
        'size_units' => 'binary',
        'size_labels' => 'Rozmiar, Size, Total size, Wielkość, Rozmiar całkowity',
        'kind_labels' => 'Serial, Typ, Type, Rodzaj',
        'series_values' => 'Series, Serial, Miniserial, Miniseries, Sitcom',
        'other_values' => 'Music, Muzyka, Album, Game, Gra, Video Game, Software, Program, Aplikacja, App, E-book, Ebook, Książka, Audiobook, Komiks',
        'seasons_labels' => 'Sezony, Seasons, Liczba sezonów',
        'episodes_labels' => 'Epizody, Odcinki, Episodes, Ilość odcinków, Liczba odcinków',
        'year_labels' => 'Rok premiery, Rok produkcji, Rok wydania, Year, Released',
        'duration_labels' => 'Czas trwania, Duration, Runtime, Długość',
        'series_from_counts' => '1',
        'series_from_pattern' => '1',
        'seasons_from_pattern' => '1',
        'language_words' => "pl: PL, Polish, Polski, Lektor, Dubbing, Napisy\nen: EN, ENG, English, Angielski\nde: GER, German, Deutsch\nfr: FRE, French\nes: SPA, Spanish\nit: ITA, Italian\nja: JPN, JAP, Japanese\nko: KOR, Korean\nmulti: Multi",
    ];

    private const MAX_LABELS = 30;
    private const MAX_LABEL_LENGTH = 60;

    /**
     * @param string[] $sizeSources ordered subset of SIZE_SOURCES
     * @param string[] $sizeLabels
     * @param string[] $kindLabels
     * @param string[] $seriesValues
     * @param string[] $seasonsLabels
     * @param string[] $episodesLabels
     * @param string[] $yearLabels
     * @param string[] $durationLabels
     */
    public function __construct(
        public readonly array $sizeSources,
        public readonly bool $binaryUnits,
        public readonly array $sizeLabels,
        public readonly array $kindLabels,
        public readonly array $seriesValues,
        public readonly array $otherValues,
        public readonly array $seasonsLabels,
        public readonly array $episodesLabels,
        public readonly array $yearLabels,
        public readonly array $durationLabels,
        public readonly bool $seriesFromCounts,
        public readonly bool $seriesFromPattern,
        public readonly bool $seasonsFromPattern,
        public readonly array $languages,
    ) {
    }

    public static function defaults(): self
    {
        return self::fromArray([]);
    }

    public static function fromSettings(SettingsRepositoryInterface $settings): self
    {
        $raw = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $raw[$key] = $settings->get('tryhackx-homepage-blocks.meta_' . $key);
        }

        return self::fromArray($raw);
    }

    /**
     * @param array<string, mixed> $raw setting values by suffix; null / '' fall back to the default
     */
    public static function fromArray(array $raw): self
    {
        $get = function (string $key) use ($raw): string {
            $value = $raw[$key] ?? null;
            if (is_bool($value)) {
                return $value ? '1' : '0';
            }

            return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : self::DEFAULTS[$key];
        };

        $sources = [];
        foreach (preg_split('/[\s,;]+/', strtolower($get('size_sources'))) ?: [] as $source) {
            if (in_array($source, self::SIZE_SOURCES, true) && ! in_array($source, $sources, true)) {
                $sources[] = $source;
            }
        }

        return new self(
            $sources,
            $get('size_units') !== 'decimal',
            self::list($get('size_labels')),
            self::list($get('kind_labels')),
            self::list($get('series_values')),
            self::list($get('other_values')),
            self::list($get('seasons_labels')),
            self::list($get('episodes_labels')),
            self::list($get('year_labels')),
            self::list($get('duration_labels')),
            $get('series_from_counts') === '1',
            $get('series_from_pattern') === '1',
            $get('seasons_from_pattern') === '1',
            MediaWords::languages($get('language_words')),
        );
    }

    public function signature(): string
    {
        return substr(sha1(json_encode([MetaExtractor::VERSION, get_object_vars($this)]) ?: ''), 0, 8);
    }

    /** @return string[] */
    public static function list(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[,\n\r;]+/u', $raw) ?: [] as $item) {
            $item = trim(preg_replace('/\s+/u', ' ', $item) ?? '');
            $item = rtrim($item, ': ');
            if ($item === '' || mb_strlen($item) > self::MAX_LABEL_LENGTH) {
                continue;
            }
            $key = mb_strtolower($item);
            if (! isset($out[$key])) {
                $out[$key] = $item;
            }
            if (count($out) >= self::MAX_LABELS) {
                break;
            }
        }

        return array_values($out);
    }
}
