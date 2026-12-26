<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Discussion\Discussion;
use Flarum\Http\UrlGenerator;
use Flarum\Post\CommentPost;

class PostSource
{
    public function __construct(protected UrlGenerator $url)
    {
    }

    public static function raw(object $post): string
    {
        return (string) ($post->getRawOriginal('content') ?? $post->getAttributes()['content'] ?? '');
    }

    public static function isFirst(object $post): bool
    {
        return (int) ($post->discussion?->first_post_id ?? 0) === (int) $post->id;
    }

    public static function firstOf(?Discussion $discussion): ?CommentPost
    {
        $id = (int) ($discussion?->first_post_id ?? 0);

        if ($id < 1) {
            return null;
        }

        $post = CommentPost::query()->where('posts.type', 'comment')->whereKey($id)->first();
        $post?->setRelation('discussion', $discussion);

        return $post;
    }

    public function link(int $discussionId, ?string $slug = null, ?int $near = null): ?string
    {
        try {
            return $this->url->to('forum')->route('discussion', ['id' => $discussionId.($slug ? "-$slug" : '')] + ($near === null ? [] : ['near' => $near]));
        } catch (\Throwable) {
            return null;
        }
    }
}
