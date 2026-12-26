<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class PostTrackerState
{
    /**
     * @var array<int, array<int, array<int, array{hash: string, state: string, note: ?string}>>>
     */
    protected array $topics = [];

    public function __construct(protected ConnectionInterface $db, protected TrackerWhitelistClient $client, protected ForumMagnets $magnets)
    {
    }

    public function seenBy(User $actor, Post $post): bool
    {
        return $actor->id && $this->client->isEnabled() && $this->magnets->enabled() && ((int) $post->user_id === (int) $actor->id || $actor->can('edit', $post));
    }

    /**
     * @return array<int, array{hash: string, state: string, note: ?string}>
     */
    public function of(Post $post): array
    {
        $topic = $this->topics[$post->discussion_id] ??= $this->db->table(ForumMagnets::TABLE.' as magnets')
            ->join(TrackerHashes::TABLE.' as hashes', 'hashes.hash', '=', 'magnets.hash')
            ->where('magnets.discussion_id', $post->discussion_id)
            ->where('hashes.state', '!=', TrackerHashes::REMOVED)
            ->get(['magnets.post_id', 'magnets.hash', 'hashes.state', 'hashes.note'])
            ->groupBy('post_id')
            ->map(fn ($rows): array => $rows->map(fn (object $row): array => ['hash' => $row->hash, 'state' => $row->state, 'note' => $row->note])->all())
            ->all();

        return $topic[$post->id] ?? [];
    }
}
