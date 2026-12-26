<?php

namespace TryHackX\HomepageBlocks\Api;

use Flarum\Discussion\Discussion;
use Illuminate\Database\ConnectionInterface;
use TryHackX\HomepageBlocks\Meta\MetaCorrections;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class TopicData
{
    protected const SHOWN = ['is_series', 'size_bytes', 'year_start', 'year_end', 'duration_min', 'seasons', 'episodes', 'quality', 'source', 'video', 'language'];

    public function __construct(protected ConnectionInterface $db, protected MetaCorrections $corrections)
    {
    }

    /**
     * @return array{values: array<string, int|string|null>, manual: array<int, string>}|null
     */
    public function of(Discussion $discussion): ?array
    {
        $row = $this->db->table(MetaIndexer::TABLE)->where('discussion_id', $discussion->id)->first(self::SHOWN);

        return $row === null ? null : [
            'values' => array_map(fn (mixed $value): mixed => is_string($value) ? trim($value, ',') : $value, (array) $row),
            'manual' => array_keys($this->corrections->of([$discussion->id])[$discussion->id] ?? []),
        ];
    }
}
