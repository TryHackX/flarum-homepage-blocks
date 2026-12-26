<?php

namespace TryHackX\HomepageBlocks\Search;

final class LikeContains
{
    public const ESCAPE = '!';

    public static function tooShort(string $value): bool
    {
        return mb_strlen($value) < (preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $value) ? 1 : 2);
    }

    public static function pattern(string $value): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value) . '%';
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     * @param string $column qualified ("discussions.title"); wrap() adds the table prefix and quoting
     */
    public static function where($query, string $column, string $value, bool $negate = false): void
    {
        $query->whereRaw(
            $query->getGrammar()->wrap($column) . ($negate ? ' not like ' : ' like ') . "? escape '" . self::ESCAPE . "'",
            [self::pattern($value)]
        );
    }
}
