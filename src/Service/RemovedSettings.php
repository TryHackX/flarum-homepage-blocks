<?php

namespace TryHackX\HomepageBlocks\Service;

use Illuminate\Database\Schema\Builder;

class RemovedSettings
{
    /**
     * @return array{up: \Closure(Builder): void, down: \Closure(): void} down brings nothing back: an older version starts from its own defaults, which an empty row would hide
     */
    public static function migration(string ...$names): array
    {
        $keys = array_map(fn (string $name): string => 'tryhackx-homepage-blocks.'.$name, $names);

        return [
            'up' => function (Builder $schema) use ($keys): void {
                $schema->getConnection()->table('settings')->whereIn('key', $keys)->delete();
            },
            'down' => function (): void {
            },
        ];
    }
}
