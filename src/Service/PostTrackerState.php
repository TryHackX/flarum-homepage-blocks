<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class PostTrackerState
{
    /**
     * @var array<int, int> ids of the posts nobody has looked up yet
     */
    protected array $waiting = [];

    /**
     * @var array<int, array<int, array{hash: string, state: string, note: ?string}>>
     */
    protected array $found = [];

    public function __construct(protected ConnectionInterface $db, protected TrackerWhitelistClient $client, protected ForumMagnets $magnets)
    {
    }

    public function seenBy(User $actor, Post $post): bool
    {
        return $actor->id && $this->client->isEnabled() && $this->magnets->enabled() && ((int) $post->user_id === (int) $actor->id || $actor->can('edit', $post));
    }

    /**
     * @return \Closure(): array<int, array{hash: string, state: string, note: ?string}> Flarum calls it after the last post of the list, so one query serves them all
     */
    public function of(Post $post): \Closure
    {
        $this->waiting[] = $post->id;

        return function () use ($post): array {
            $this->lookUp();

            return $this->found[$post->id];
        };
    }

    protected function lookUp(): void
    {
        if (! $this->waiting) {
            return;
        }

        $rows = $this->db->table(ForumMagnets::TABLE.' as magnets')
            ->join(TrackerHashes::TABLE.' as hashes', 'hashes.hash', '=', 'magnets.hash')
            ->whereIn('magnets.post_id', $this->waiting)
            ->where('hashes.state', '!=', TrackerHashes::REMOVED)
            ->get(['magnets.post_id', 'magnets.hash', 'hashes.state', 'hashes.note']);

        $this->found = array_fill_keys($this->waiting, []) + $this->found;
        $this->waiting = [];

        foreach ($rows as $row) {
            $this->found[$row->post_id][] = ['hash' => $row->hash, 'state' => $row->state, 'note' => $row->note];
        }
    }
}
