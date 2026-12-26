<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class MagnetSender
{
    public const MOST_IN_A_CALL = 500;

    protected const CHUNK = 50;

    /**
     * @var array<int, string>|null
     */
    protected ?array $hosts = null;

    public function __construct(
        protected TrackerWhitelistClient $client,
        protected PostSource $source,
        protected VisiblePosts $posts,
        protected TrackerHashes $hashes,
        protected SubmitRight $right
    ) {
    }

    /**
     * @return array{array<string, array{magnet: ?string, name: ?string}>, array<string, array{magnet: ?string, name: ?string}>, int} to send, without our tracker, and how many of a person without permission
     */
    public function found(object $post, ?string $raw = null): array
    {
        $found = MagnetExtractor::extract($raw ?? PostSource::raw($post), $this->client->detectBareHashes());

        if ($found && ! $this->right->has($post->user_id === null ? null : (int) $post->user_id)) {
            return [[], [], count($found)];
        }

        return [...$this->pointingAtUs($found), 0];
    }

    /**
     * @return array<int, string>
     */
    public function hashesIn(string $text): array
    {
        return array_map('strval', array_keys($this->pointingAtUs(MagnetExtractor::extract($text, $this->client->detectBareHashes()))[0]));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function itemsOf(Discussion $discussion, ?int $postId = null): array
    {
        $items = [];

        $this->posts->query()
            ->where('posts.discussion_id', $discussion->id)
            ->when($postId !== null, fn ($query) => $query->whereKey($postId))
            ->select('posts.id', 'posts.number', 'posts.discussion_id', 'posts.user_id', 'posts.content')
            ->chunkById(self::CHUNK, function ($posts) use (&$items, $discussion): void {
                foreach ($posts as $post) {
                    $items += $this->items($post->setRelation('discussion', $discussion), $this->found($post)[0]);
                }
            }, 'posts.id', 'id');

        return $items;
    }

    /**
     * @param array<string, array{magnet: ?string, name: ?string}> $found
     * @return array<string, array<string, mixed>>
     */
    public function items(CommentPost $post, array $found): array
    {
        if (! $found) {
            return [];
        }

        $ref = array_filter([
            'post_id' => (int) $post->id,
            'discussion_id' => (int) $post->discussion_id,
            'first' => PostSource::isFirst($post),
            'url' => $this->source->link((int) $post->discussion_id, $post->discussion?->slug, (int) $post->number),
        ]);
        $items = [];

        foreach ($found as $hash => ['magnet' => $magnet, 'name' => $name]) {
            $address = $magnet ? ['magnet' => "magnet:?xt=urn:btih:$hash".($name ? '&dn='.rawurlencode($name) : '')] : ['hash' => $hash];
            $items[$hash] = ['ref' => $ref] + $address + ($name ? ['name' => $name] : []);
        }

        return $items;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     * @return array<string, mixed>
     */
    public function send(array $items, ?int $timeout = null): array
    {
        $summary = [];
        $queue = array_chunk($items, self::MOST_IN_A_CALL, true);

        while ($queue) {
            $chunk = array_shift($queue);
            $answer = $this->client->submit(array_values($chunk), 'forum', $timeout);

            if (! $answer['ok'] && (int) $answer['status'] === 413 && count($chunk) > 1) {
                array_unshift($queue, ...array_chunk($chunk, (int) ceil(count($chunk) / 2), true));

                continue;
            }

            if (! $answer['ok']) {
                return $answer + ['summary' => $summary];
            }

            $this->hashes->answered($chunk, (array) ($answer['json']['results'] ?? []));

            foreach ((array) ($answer['json']['summary'] ?? []) as $name => $count) {
                $summary[$name] = ($summary[$name] ?? 0) + (int) $count;
            }
        }

        return ['ok' => true, 'summary' => $summary];
    }

    protected function pointingAtUs(array $found): array
    {
        if (! $this->client->requireTracker()) {
            return [$found, []];
        }

        $this->hosts ??= $this->client->trackerHosts();

        if (! $this->hosts) {
            $this->client->noteEmptyTrackerHosts();

            return [[], $found];
        }

        return $found ? MagnetExtractor::filterByTrackerHosts($found, $this->hosts) : [[], []];
    }
}
