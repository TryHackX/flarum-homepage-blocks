<?php

namespace TryHackX\HomepageBlocks\Meta;

use TryHackX\HomepageBlocks\Service\MagnetExtractor;

final class MetaExtractor
{
    public const VERSION = 3;

    public const MAX_SIZE_BYTES = 9_000_000_000_000_000;

    private const MAX_TEXT = 200_000;

    private const NUMBER = '(\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+(?:[.,]\d+)?|\d+(?:[.,]\d+)*)';

    private const UNITS = 'TiB|GiB|MiB|KiB|TB|GB|MB|KB|bytes|B';

    public function __construct(private ExtractorConfig $config)
    {
    }

    /**
     * @return array<string, int|float|string|null>
     */
    public function extract(string $title, ?string $xml): array
    {
        $text = self::plainText($xml);
        $c = $this->config;

        $size = null;
        $source = null;
        foreach ($c->sizeSources as $candidate) {
            $size = match ($candidate) {
                'magnet' => $this->sizeFromMagnets($xml),
                'post' => $this->sizeFromPost($text),
                'title' => $this->sizeFromTitle($title),
                default => null,
            };
            if ($size !== null) {
                $source = $candidate;
                break;
            }
        }

        $seasons = null;
        $value = $this->labelValue($text, $c->seasonsLabels);
        if ($value !== null) {
            $seasons = self::seasonsCount($value);
        }
        $episodes = null;
        $value = $this->labelValue($text, $c->episodesLabels);
        if ($value !== null) {
            $episodes = self::episodesCount($value);
        }

        $kindValue = $this->labelValue($text, $c->kindLabels);
        $kindSays = null;
        $other = false;
        if ($kindValue !== null) {
            $kindSays = $this->matchesAny($kindValue, $c->seriesValues);
            $other = ! $kindSays && $this->matchesAny(preg_split('/[,;\/|]/u', $kindValue)[0] ?? '', $c->otherValues);
        }
        $isFilm = $kindValue !== null && preg_match('/(?<!\p{L})(?:film|movie|video|short)/iu', $kindValue);
        $patternSeason = self::highestSeasonFromPattern($title . "\n" . $text) ?? ($isFilm ? null : self::seasonFromTitle($title));
        if ($seasons === null && $c->seasonsFromPattern && $patternSeason !== null) {
            $seasons = $patternSeason;
        }

        [$yearStart, $yearEnd] = $this->years($title, $text);
        $duration = $this->duration($text);

        $imdb = self::externalRating($text, 'IMDb');
        $filmweb = self::externalRating($text, 'Filmweb');
        $isSeries = null;
        if ($other) {
            $isSeries = null;
        } elseif ($kindSays === true
            || ($c->seriesFromCounts && ($this->labelledSeasons($text) || ($episodes !== null && $episodes >= 2)))
            || ($c->seriesFromPattern && $patternSeason !== null)) {
            $isSeries = 1;
        } elseif ($kindSays === false || ($size !== null && ($yearStart !== null || $duration !== null || $imdb !== null || $filmweb !== null))) {
            $isSeries = 0;
        }

        return [
            'size_bytes' => $size,
            'size_source' => $source,
            'is_series' => $isSeries,
            'seasons' => $seasons,
            'episodes' => $episodes,
            'year_start' => $yearStart,
            'year_end' => $yearEnd,
            'duration_min' => $duration,
            'imdb_rating' => $imdb,
            'filmweb_rating' => $filmweb,
        ] + MediaWords::read($title, $c->languages);
    }

    public static function plainText(?string $xml): string
    {
        if ($xml === null || $xml === '') {
            return '';
        }
        $xml = mb_scrub($xml, 'UTF-8');
        $text = preg_match('/^\s*<[rt][ >\/]/', $xml) ? self::removeFormatting($xml) : $xml;
        $text = str_replace(["\r\n", "\r"], "\n", mb_substr($text, 0, self::MAX_TEXT));
        $text = preg_replace('~\[/?(?:b|i|u|s|em|strong|color|colour|size|font|center|left|right|justify|quote|spoiler|h[1-6]|list|\*)(?:=[^\]\n]{0,40})?\]~i', '', $text) ?? $text;

        return preg_replace('~(\*\*|__)~', '', $text) ?? $text;
    }

    private static function removeFormatting(string $xml): string
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            if ($dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT) && $dom->documentElement !== null) {
                foreach (iterator_to_array((new \DOMXPath($dom))->query('//e | //s') ?: []) as $node) {
                    $node->parentNode?->removeChild($node);
                }

                return $dom->documentElement->textContent;
            }
        } catch (\Throwable) {
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param string[] $labels
     */
    public function labelValue(string $text, array $labels): ?string
    {
        if ($text === '' || ! $labels) {
            return null;
        }
        $alternatives = implode('|', array_map(fn (string $l) => preg_quote($l, '/'), $labels));
        $pattern = '/(?:^|[,;|•·▪►*]|\s-\s)[ \t\x{00A0}]*(?:' . $alternatives . ')[ \t\x{00A0}]*(?::|：|\s[-–]\s)[ \t\x{00A0}]*([^\n]{0,300})/miu';
        if (! preg_match($pattern, $text, $m)) {
            return null;
        }
        $value = $m[1];
        if (preg_match('/,\s*[\p{L}][\p{L}\p{N} ()\/._\'-]{0,40}?\s*[:：](?!\/\/)/u', $value, $next, PREG_OFFSET_CAPTURE)) {
            $value = substr($value, 0, $next[0][1]);
        }
        $value = preg_replace('/^[\s\x{00A0},.;]+|[\s\x{00A0},.;]+$/u', '', $value) ?? '';

        return $value === '' ? null : $value;
    }

    /** @param string[] $words */
    private function matchesAny(string $value, array $words): bool
    {
        foreach ($words as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '(?![\p{L}\p{N}])/iu', $value)) {
                return true;
            }
        }

        return false;
    }

    private function labelledSeasons(string $text): bool
    {
        $value = $this->labelValue($text, $this->config->seasonsLabels);

        return $value !== null && (bool) preg_match('/[1-9]/', $value);
    }

    private function sizeFromPost(string $text): ?int
    {
        $value = $this->labelValue($text, $this->config->sizeLabels);
        if ($value === null) {
            return null;
        }
        if (! preg_match('/' . self::NUMBER . '\s*(' . self::UNITS . ')(?![\p{L}\/])/iu', $value, $m)) {
            return null;
        }

        return $this->bytes($m[1], $m[2]);
    }

    private function sizeFromTitle(string $title): ?int
    {
        $token = self::NUMBER . '\s*(TiB|GiB|MiB|KiB|TB|GB|MB|KB)(?![\p{L}\/])';
        if (! preg_match('/[\[(]\s*' . $token . '\s*[\])]/u', $title, $m)
            && ! preg_match('/(?<![\d.,])(\d+(?:[.,]\d+)?)\s*(TiB|GiB|MiB|KiB|TB|GB|MB|KB)(?![\p{L}\/])/u', $title, $m)) {
            return null;
        }

        return $this->bytes($m[1], $m[2]);
    }

    private function sizeFromMagnets(?string $xml): ?int
    {
        if ($xml === null || $xml === '' || stripos($xml, 'magnet:') === false) {
            return null;
        }
        $total = 0;
        $seen = 0;
        foreach (MagnetExtractor::extract($xml) as $entry) {
            $uri = $entry['magnet'] ?? null;
            if (! is_string($uri) || ! preg_match('/[?&]xl=(\d{1,19})(?!\d)/i', $uri, $m)) {
                return null;
            }
            $total += (int) $m[1];
            $seen++;
            if ($total > self::MAX_SIZE_BYTES) {
                return null;
            }
        }

        return $seen > 0 && $total > 0 ? $total : null;
    }

    public function bytes(string $number, string $unit): ?int
    {
        if (preg_match('/^(?:b|bytes|ki?b|mi?b)$/i', trim($unit)) && preg_match('/^\d{1,3}[.,]\d{3}$/', trim($number))) {
            $number = str_replace(['.', ','], '', $number);
        }
        $value = self::parseNumber($number);
        $factor = self::unitFactor($unit, $this->config->binaryUnits);
        if ($value === null || $factor === null || $value <= 0) {
            return null;
        }
        $bytes = $value * $factor;
        if ($bytes > self::MAX_SIZE_BYTES) {
            return null;
        }

        return max(1, (int) round($bytes));
    }

    public static function unitFactor(string $unit, bool $binary): ?float
    {
        $u = strtolower(trim($unit));
        if ($u === 'b' || $u === 'bytes') {
            return 1.0;
        }
        if (! preg_match('/^([kmgt])(i?)b$/', $u, $m)) {
            return null;
        }
        $power = strpos('kmgt', $m[1]) + 1;
        $base = ($m[2] === 'i' || $binary) ? 1024 : 1000;

        return (float) ($base ** $power);
    }

    public static function parseNumber(string $raw): ?float
    {
        $s = preg_replace('/[ \x{00A0}\x{202F}\']/u', '', trim($raw)) ?? '';
        if ($s === '' || ! preg_match('/^\d[\d.,]*$/', $s)) {
            return null;
        }
        $dot = strrpos($s, '.');
        $comma = strrpos($s, ',');
        if ($dot !== false && $comma !== false) {
            $decimal = $dot > $comma ? '.' : ',';
            $group = $decimal === '.' ? ',' : '.';
            $s = str_replace($group, '', $s);
            $s = str_replace($decimal, '.', $s);
        } elseif ($comma !== false) {
            $s = substr_count($s, ',') > 1 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        } elseif ($dot !== false && substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    public static function countValue(string $value): ?int
    {
        if (! preg_match('/' . self::NUMBER . '\s*([kK])?(?![\p{L}])/u', $value, $m)) {
            return null;
        }
        $n = self::parseNumber($m[1]);
        if ($n === null) {
            return null;
        }
        if (! empty($m[2])) {
            $n *= 1000;
        }

        return self::bounded((int) round($n), 1, 100_000);
    }

    public static function episodesCount(string $value): ?int
    {
        $plain = preg_replace('/\([^)]*\)/u', ' ', $value) ?? $value;
        if (preg_match('/(?<![\p{L}\d])E?(\d{1,5})\s*[-–—]\s*E?(\d{1,5})(?!\d)/iu', $plain, $m) && (int) $m[2] >= (int) $m[1]) {
            return self::bounded((int) $m[2] - (int) $m[1] + 1, 1, 100_000);
        }

        return self::countValue($value);
    }

    public static function seasonFromTitle(string $title): ?int
    {
        $best = 0;
        foreach ([
            '/(?<![\p{L}\p{N}])S\d{2}\s*[-–—]\s*S?(\d{2})(?![\p{L}\p{N}])/iu',
            '/(?<![\p{L}\p{N}])S(0\d)(?![\p{L}\p{N}])/iu',
            '/(?<![\p{L}\p{N}])S([1-4]\d)(?=[\s._-]+(?:complete|pack|2160p|1080p|720p|480p|web|bluray|multi|pl)(?![\p{L}\p{N}]))/iu',
            '/(?<!\p{L})(?:seasons?|sezon(?:y|ów)?)\s*(?:\d{1,2}\s*[-–—]\s*)?(\d{1,2})(?!\d)/iu',
        ] as $pattern) {
            if (preg_match_all($pattern, $title, $m)) {
                $best = max($best, ...array_map('intval', $m[1]));
            }
        }

        return self::bounded($best, 1, 99);
    }

    public static function highestSeasonFromPattern(string $text): ?int
    {
        if (! preg_match_all('/(?<![\p{L}\p{N}])S(\d{1,2})[ ._-]?E\d{1,4}(?![\p{N}])/iu', $text, $m)) {
            return null;
        }

        return self::bounded(max(array_map('intval', $m[1])), 1, 99);
    }

    public static function seasonsCount(string $value): ?int
    {
        $value = preg_replace('/\([^)]*\)/u', ' ', $value) ?? $value;
        $count = 0;
        $rest = preg_replace_callback('/(?<![\p{L}\d])S?(\d{1,3})\s*[-–—]\s*S?(\d{1,3})(?!\d)/iu', function (array $m) use (&$count): string {
            [$a, $b] = [(int) $m[1], (int) $m[2]];
            if ($b >= $a) {
                $count += $b - $a + 1;
            }

            return ' ';
        }, $value) ?? $value;
        preg_match_all('/(?<!\d)\d{1,3}(?!\d)/', $rest, $m);
        $singles = array_map('intval', $m[0] ?? []);

        if ($count === 0 && count($singles) === 1) {
            return self::bounded($singles[0], 1, 500);
        }

        return self::bounded($count + count($singles), 1, 500);
    }

    public const ONGOING = 9999;

    /**
     * @return array{0: ?int, 1: ?int} [start, end]; end = ONGOING while running, = start when unknown
     */
    private function years(string $title, string $text): array
    {
        $ranges = [];
        $value = $this->labelValue($text, $this->config->yearLabels);
        if ($value !== null) {
            $ranges[] = self::yearRange($value);
        }
        if (preg_match('/\(\s*(\d{4})\s*(?:([-–—])\s*(\d{4})?\s*)?\)/u', $title, $m)) {
            $ranges[] = self::yearRange($m[0]);
        }

        $ranges = array_filter($ranges, fn (array $r) => $r[0] !== null);
        if (! $ranges) {
            return [null, null];
        }

        return [min(array_column($ranges, 0)), max(array_column($ranges, 1))];
    }

    public static function yearRange(string $value): array
    {
        if (! preg_match_all('/(?<!\d)(\d{4})(?!\d)/', $value, $m)) {
            return [null, null];
        }
        $years = array_values(array_filter(array_map(fn ($y) => self::plausibleYear((int) $y), $m[1])));
        if (! $years) {
            return [null, null];
        }
        $start = min($years);
        $end = max($years);
        if (count($years) === 1 && preg_match('/\d{4}\s*[-–—]\s*(?:$|\)|…|\.\.\.|obecnie|present|now)/iu', $value)) {
            $end = self::ONGOING;
        }

        return [$start, $end];
    }

    private static function plausibleYear(int $year): ?int
    {
        return $year >= 1870 && $year <= (int) date('Y') + 2 ? $year : null;
    }

    private function duration(string $text): ?int
    {
        $value = $this->labelValue($text, $this->config->durationLabels);

        return $value === null ? null : self::durationMinutes($value);
    }

    public static function durationMinutes(string $value): ?int
    {
        $value = str_replace(['\\', '~', '≈', '±'], ' ', $value);
        $parts = preg_split('/\s+[-–—\/]\s+|\s*\|\s*/u', $value) ?: [];
        $sum = 0.0;
        $count = 0;
        foreach (array_slice($parts, 0, 20) as $part) {
            $minutes = self::partMinutes($part);
            if ($minutes !== null) {
                $sum += $minutes;
                $count++;
            }
        }
        if ($count === 0) {
            return null;
        }

        return self::bounded((int) round($sum / $count), 1, 6000);
    }

    private static function partMinutes(string $part): ?float
    {
        $part = mb_strtolower(trim($part));
        if ($part === '') {
            return null;
        }
        if (preg_match('/(?<!\d)(\d{1,3}):(\d{2})(?::(\d{2}))?(?!\d)/', $part, $m)) {
            return ! isset($m[3]) && (int) $m[1] > 9
                ? (int) $m[1] + (int) $m[2] / 60
                : (int) $m[1] * 60 + (int) $m[2] + (isset($m[3]) ? (int) $m[3] / 60 : 0);
        }
        $total = 0.0;
        $found = false;
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:h|hr|hrs|hours?|godz\.?|godzin[ay]?|godzina)(?![\p{L}])/u', $part, $m)) {
            $total += (float) str_replace(',', '.', $m[1]) * 60;
            $found = true;
        }
        if (preg_match('/(\d+)\s*(?:m|min|mins|minut[ay]?|minutes?)(?![\p{L}])\.?/u', $part, $m)) {
            $total += (int) $m[1];
            $found = true;
        }
        if (preg_match('/(\d+)\s*(?:s|sec|secs|sek|seconds?|sekund[ay]?)(?![\p{L}])\.?/u', $part, $m)) {
            $total += (int) $m[1] / 60;
            $found = true;
        }
        if (! $found && preg_match('/^(\d{1,4})$/', $part, $m)) {
            $total = (int) $m[1];
            $found = true;
        }

        return $found && $total > 0 ? $total : null;
    }

    public static function externalRating(string $text, string $site): ?float
    {
        if ($text === '' || ! preg_match('/(?<![\p{L}])' . preg_quote($site, '/') . '(?![\p{L}])[^\d\n]{0,20}(\d{1,2}(?:[.,]\d{1,2})?)\s*\/\s*10(?!\d)/iu', $text, $m)) {
            return null;
        }
        $value = (float) str_replace(',', '.', $m[1]);

        return $value >= 0 && $value <= 10 ? round($value, 1) : null;
    }

    private static function bounded(int $value, int $min, int $max): ?int
    {
        return $value >= $min && $value <= $max ? $value : null;
    }
}
