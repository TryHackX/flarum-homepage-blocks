<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use TryHackX\HomepageBlocks\Api\FieldLengthModifier;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class TopicPlanner
{
    public function __construct(
        protected TrackerWhitelistClient $client,
        protected PostSource $source,
        protected VisiblePosts $posts,
        protected MagnetSender $magnets,
        protected FieldLengthModifier $length
    ) {
    }

    /**
     * @param array<string, mixed>|null $sent what the tracker already has
     * @param array<int, string>|null $eligible hashes that may be described, null to read them from the post
     * @return array<string, mixed>
     */
    public function plan(int $discussionId, ?CommentPost $first, bool $visible, ?array $sent, array $limits, int $position = 0, ?array $eligible = null): array
    {
        $raw = $first === null ? '' : PostSource::raw($first);
        $present = $first === null ? [] : array_keys(MagnetExtractor::extract($raw, true));
        $eligible ??= $first === null ? [] : array_keys($this->magnets->found($first, $raw)[0]);
        $plan = DescriptionPayload::plan($sent, $visible, $present, $eligible);
        $postId = (int) ($first?->id ?? $sent['post_id'] ?? 0);
        $withdraw = $limits['withdraw'] === true && $postId > 0;
        $topics = $plan['describe'] && $first !== null ? $this->texts($first, $plan['describe'], $limits) : [];

        foreach ($withdraw ? ['withdraw' => false, 'gone' => true] : [] as $list => $gone) {
            if ($plan[$list]) {
                array_push($topics, ...DescriptionPayload::hidden($discussionId, $postId, $plan[$list], $gone, $limits['hashes']));
            }
        }

        return [
            'discussion_id' => $discussionId,
            'post_id' => $postId,
            'position' => $position,
            'visible' => $visible,
            'sent' => $sent,
            'topics' => $topics,
            'hidden' => $withdraw && ($plan['withdraw'] || $plan['gone']),
            'keep' => $withdraw ? $plan['keep'] : array_values(array_unique([...$sent['hashes'] ?? [], ...$plan['describe']])),
            'sha' => DescriptionPayload::fingerprint($topics),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public function stale(array $rows, array $limits): array
    {
        $ids = array_column($rows, 'discussion_id');
        $discussions = Discussion::query()->whereIn('id', $ids)->get()->keyBy('id');
        $visible = $ids ? $this->posts->query(true)->whereIn('posts.discussion_id', $ids)->pluck('posts.discussion_id')->flip() : collect();
        $gone = array_filter($rows, fn (array $row): bool => ! $discussions->has($row['discussion_id']) || ($row['visible'] && ! $visible->has($row['discussion_id'])));

        return array_map(fn (array $row): array => $this->plan($row['discussion_id'], PostSource::firstOf($discussions->get($row['discussion_id'])), false, $row, $limits, $row['post_id']), array_values($gone));
    }

    /**
     * @param array<int, string> $hashes
     * @return array<int, array<string, mixed>>
     */
    protected function texts(CommentPost $post, array $hashes, array $limits): array
    {
        $most = $this->length->contentMaxLength();
        $user = $post->user;
        $link = $this->source->link((int) $post->discussion_id, $post->discussion?->slug);

        return array_map(fn (array $topic): array => $topic + ['audience' => $this->client->audience()], DescriptionPayload::topics(
            (int) $post->discussion_id,
            (int) $post->id,
            $link !== null && strlen($link) > DescriptionPayload::MAX_URL ? $this->source->link((int) $post->discussion_id) : $link,
            $user ? ['id' => (string) $user->id, 'name' => (string) $user->display_name] : null,
            $post->edited_at ?? $post->created_at,
            $post->content,
            min($most, $limits['chars'] ?? $most),
            $hashes,
            $limits['hashes'],
            empty($limits['tags']) ? null : $this->tags($post)
        ));
    }

    protected function tags(CommentPost $post): ?array
    {
        try {
            $tags = $post->discussion?->tags()->whereVisibleTo($this->posts->viewer())->with('parent')->get();
        } catch (\Throwable) {
            return null;
        }

        return $tags === null ? null : DescriptionPayload::tagList($tags->map(fn ($tag): array => [
            'slug' => (string) $tag->slug,
            'name' => (string) $tag->name,
            'color' => $tag->color,
            'position' => $tag->position,
            'parent' => $tag->parent?->slug,
        ])->all());
    }
}
