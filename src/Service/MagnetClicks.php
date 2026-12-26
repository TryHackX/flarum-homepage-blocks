<?php

namespace TryHackX\HomepageBlocks\Service;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use TryHackX\MagnetLink\PostClicks;

class MagnetClicks
{
    public function __construct(protected ConnectionInterface $db)
    {
    }

    /**
     * @param callable(Builder): mixed $having conditions on clicks and last_click of every magnet of a topic
     */
    public function topics(callable $having): Builder
    {
        $topics = $this->db->query()->fromSub($this->perMagnet(), 'magnets')->select('topic_id')->groupBy('topic_id');
        $having($topics);

        return $topics;
    }

    protected function perMagnet(): Builder
    {
        [$table, $clicks, $last] = $this->counted() ? ['magnet_post_clicks', 'sum(clicks)', 'last_clicked_at'] : ['magnet_clicks', 'count(*)', 'click_time'];

        return $this->db->table($table)
            ->join('posts', 'posts.id', '=', "$table.post_id")
            ->groupBy('posts.discussion_id', "$table.magnet_link_id")
            ->select('posts.discussion_id as topic_id')
            ->selectRaw("$clicks as clicks, max($last) as last_click");
    }

    protected function counted(): bool
    {
        return class_exists(PostClicks::class);
    }
}
