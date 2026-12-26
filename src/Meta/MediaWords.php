<?php

namespace TryHackX\HomepageBlocks\Meta;

final class MediaWords
{
    public const QUALITIES = ['2160p', '1440p', '1080p', '720p', '576p', '480p'];
    public const SOURCES = ['remux', 'bluray', 'web', 'hdtv', 'dvd', 'cam'];
    public const LANGUAGE = '/^[a-z]{2,8}$/';

    private const QUALITY_WORDS = [
        '2160p' => '2160[pi]|4k|uhd',
        '1440p' => '1440p',
        '1080p' => '1080[pi]|full[ -]?hd|fhd',
        '720p' => '720[pi]|hd[ -]?ready',
        '576p' => '576[pi]',
        '480p' => '480[pi]',
    ];

    private const SOURCE_WORDS = [
        'cam' => 'cam(?:[ -]?rip)?|hd[ -]?cam|telesync|hd[ -]?ts|telecine|screener|dvd[ -]?scr',
        'remux' => 'remux',
        'bluray' => 'blu[ -]?ray|b[dr][ -]?rip|bdmv|bd(?:25|50|66|100)',
        'web' => 'web[ -]?dl|web[ -]?rip|web',
        'hdtv' => 'hd[ -]?tv(?:[ -]?rip)?|pdtv|tv[ -]?rip',
        'dvd' => 'dvd[ -]?rip|dvd[ -]?r|dvd[59]?',
    ];

    /**
     * @param array<string, array<int, string>> $languages code => words
     * @return array{quality: ?string, source: ?string, language: ?string}
     */
    public static function read(string $title, array $languages): array
    {
        $rest = preg_split('/[\[(]|(?<!\d)(?:19|20)\d{2}(?!\d)/', $title, 2)[1] ?? $title;
        $spoken = [];

        foreach ($languages as $code => $words) {
            if (array_filter($words, fn (string $word): bool => self::has($rest, preg_quote($word, '/'), $word !== mb_strtoupper($word)))) {
                $spoken[] = $code;
            }
        }

        return [
            'quality' => self::first($rest, self::QUALITY_WORDS),
            'source' => self::first($rest, self::SOURCE_WORDS),
            'language' => $spoken ? ','.implode(',', array_slice($spoken, 0, 6)).',' : null,
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function languages(string $raw): array
    {
        $languages = [];

        foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
            [$code, $words] = explode(':', $line, 2) + [1 => ''];
            $code = strtolower(trim($code));
            $words = ExtractorConfig::list($words);

            if (preg_match(self::LANGUAGE, $code) && $words && count($languages) < 30) {
                $languages[$code] = $words;
            }
        }

        return $languages;
    }

    private static function first(string $text, array $patterns): ?string
    {
        foreach ($patterns as $value => $pattern) {
            if (self::has($text, $pattern, true)) {
                return (string) $value;
            }
        }

        return null;
    }

    private static function has(string $text, string $pattern, bool $anyCase): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])(?:'.$pattern.')(?![\p{L}\p{N}])/u'.($anyCase ? 'i' : ''), $text) === 1;
    }
}
