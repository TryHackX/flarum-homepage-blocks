<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Post\CommentPost;
use Flarum\User\Guest;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class VisiblePosts
{
    protected ?User $viewer = null;

    protected string $audience = '';

    public function __construct(protected TrackerWhitelistClient $client, protected SentTopics $sent)
    {
    }

    public function viewer(): User
    {
        $audience = $this->client->audience();

        if ($this->viewer === null || $this->audience !== $audience) {
            $this->audience = $audience;
            $this->viewer = $audience === 'members' ? SubmitRight::member() : new Guest();
        }

        return $this->viewer;
    }

    public function query(bool $onlyFirst = false): Builder
    {
        $query = CommentPost::query()->where('posts.type', 'comment')->whereVisibleTo($this->viewer());

        return $onlyFirst ? $query->whereExists(fn ($topics) => $topics->selectRaw('1')->from('discussions')->whereColumn('discussions.first_post_id', 'posts.id')) : $query;
    }

    public function count(bool $onlyFirst = false, bool $onlyDeclined = false): int
    {
        return (int) $this->query($onlyFirst)->when($onlyDeclined, fn ($query) => $query->whereIn('posts.discussion_id', $this->sent->declined()))->count('posts.id');
    }

    public function lastId(bool $onlyFirst = false): int
    {
        return (int) ($this->query($onlyFirst)->max('posts.id') ?? 0);
    }

    public function shows(?CommentPost $post): bool
    {
        return $post !== null && $this->query()->whereKey($post->id)->exists();
    }
}
