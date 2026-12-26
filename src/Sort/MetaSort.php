<?php

namespace TryHackX\HomepageBlocks\Sort;

use Illuminate\Database\ConnectionInterface;
use Tobyz\JsonApiServer\Context;
use Flarum\Api\Sort\SortColumn;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class MetaSort extends SortColumn
{
    public const COLUMNS = ['hbSize' => 'size_bytes', 'hbYear' => 'year_start'];

    public function apply(object $query, string $direction, Context $context): void
    {
        $connection = method_exists($query, 'getConnection') ? $query->getConnection() : resolve(ConnectionInterface::class);
        self::order($query, $connection, $this->name, $direction);
    }

    public static function order(object $query, ConnectionInterface $connection, string $name, string $direction): void
    {
        $column = self::COLUMNS[$name] ?? null;
        if ($column === null) {
            return;
        }
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $sub = $connection->table(MetaIndexer::TABLE)
            ->select($column)
            ->whereColumn(MetaIndexer::TABLE . '.discussion_id', 'discussions.id')
            ->limit(1)
            ->toSql();

        $query->orderByRaw("case when ($sub) is null then 1 else 0 end")
            ->orderByRaw("($sub) $direction")
            ->orderBy('discussions.id', 'desc');
    }
}
