<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Discussion\Discussion;
use Flarum\Http\UrlGenerator;
use Flarum\Post\CommentPost;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

class ForumMagnets
{
    public const TABLE = 'homepage_magnets';
    public const SETTING = 'tryhackx-homepage-blocks.duplicates_enabled';
    public const MOST_ASKED = 20;

    public function __construct(
        protected ConnectionInterface $db,
        protected SettingsRepositoryInterface $settings,
        protected UrlGenerator $url
    ) {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::SETTING);
    }

    public function remember(CommentPost $post): void
    {
        $this->write([$post]);
    }

    /**
     * @param array<int, int> $discussionIds
     */
    public function readTopics(array $discussionIds): void
    {
        CommentPost::query()->whereIn('discussion_id', $discussionIds)->where('type', 'comment')->select(['id', 'discussion_id', 'content'])
            ->chunkById(100, fn ($posts) => $this->write($posts->all()));
    }

    /**
     * @param array<int, string> $hashes
     * @return array<int, array{hash: string, title: string, url: string}>
     */
    public function topicsWith(array $hashes, User $actor, ?int $exceptDiscussion = null): array
    {
        if (! $hashes) {
            return [];
        }

        $rows = $this->db->table(self::TABLE)
            ->whereIn('hash', array_slice($hashes, 0, self::MOST_ASKED))
            ->when($exceptDiscussion, fn ($query) => $query->where('discussion_id', '!=', $exceptDiscussion))
            ->orderBy('post_id')
            ->limit(200)
            ->get();
        $posts = CommentPost::query()->whereVisibleTo($actor)->whereNull('posts.hidden_at')->whereIn('posts.id', $rows->pluck('post_id'))->pluck('posts.id')->flip();
        $topics = Discussion::query()->whereVisibleTo($actor)->whereNull('hidden_at')->whereIn('id', $rows->pluck('discussion_id'))->get(['id', 'title', 'slug'])->keyBy('id');
        $found = [];

        foreach ($rows as $row) {
            $topic = $topics->get($row->discussion_id);

            if ($topic && $posts->has($row->post_id)) {
                $found[$topic->id] ??= ['hash' => $row->hash, 'title' => $topic->title, 'url' => $this->url->to('forum')->route('discussion', ['id' => $topic->id.($topic->slug ? "-$topic->slug" : '')])];
            }
        }

        return array_slice(array_values($found), 0, 5);
    }

    /**
     * @return array<int, string>
     */
    public function hashesOfTopic(int $discussionId): array
    {
        return $this->db->table(self::TABLE)->where('discussion_id', $discussionId)->distinct()->limit(self::MOST_ASKED)->pluck('hash')->all();
    }

    /**
     * @param array<int, CommentPost> $posts
     */
    protected function write(array $posts): void
    {
        $rows = [];

        foreach ($posts as $post) {
            foreach (array_keys(MagnetExtractor::extract(PostSource::raw($post))) as $hash) {
                $rows[] = ['hash' => (string) $hash, 'post_id' => (int) $post->id, 'discussion_id' => (int) $post->discussion_id];
            }
        }

        $this->db->table(self::TABLE)->whereIn('post_id', array_map(fn (CommentPost $post): int => (int) $post->id, $posts))->delete();

        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->table(self::TABLE)->insertOrIgnore($chunk);
        }
    }
}
