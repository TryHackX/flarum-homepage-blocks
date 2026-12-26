<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class TopicSync
{
    protected const ASK_AGAIN = 21600;

    public function __construct(
        protected TrackerWhitelistClient $client,
        protected VisiblePosts $posts,
        protected MagnetSender $magnets,
        protected TopicPlanner $planner,
        protected DescribeSender $sender,
        protected SentTopics $sent,
        protected TrackerQueue $queue
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function sync(int $discussionId, string $reason, ?int $postId): array
    {
        $discussion = Discussion::query()->find($discussionId);
        $items = $discussion && $reason !== TrackerQueue::DESCRIBE ? $this->magnets->itemsOf($discussion, $reason === TrackerQueue::POST ? $postId : null) : [];

        if ($items) {
            $answer = $this->magnets->send($items);

            if (! $answer['ok']) {
                return $this->failed($answer, false);
            }
        }

        $sent = $this->sent->get($discussionId);
        $describe = $this->client->describeEnabled();

        if (! $describe && empty($sent['visible'])) {
            return ['ok' => true];
        }

        $until = $this->client->describePausedUntil();

        if ($until !== null) {
            return ['ok' => false, 'paused' => true, 'until' => $until, 'magnets_done' => true];
        }

        $first = PostSource::firstOf($discussion);
        $visible = $this->posts->shows($first);

        if (! $describe && $visible) {
            return ['ok' => true];
        }

        $plan = $this->planner->plan($discussionId, $first, $visible, $sent, $this->client->describeLimits());

        return $plan['topics'] && ($plan['hidden'] || $sent === null || $sent['sha'] !== $plan['sha']) ? $this->describe($plan) : ['ok' => true];
    }

    /**
     * @return array{ids: array<int, int>, checked: int, next: int|null}
     */
    public function drifted(int $after, int $limit = 100): array
    {
        $describing = $this->client->describeEnabled();
        $limits = $this->client->describeLimits();
        $rows = $this->sent->page($after, $limit);
        $discussions = Discussion::query()->whereIn('id', array_column($rows, 'discussion_id'))->get()->keyBy('id');
        $ids = [];

        foreach ($rows as $row) {
            $first = PostSource::firstOf($discussions->get($row['discussion_id']));
            $plan = $this->planner->plan($row['discussion_id'], $first, $this->posts->shows($first), $row, $limits);

            if ($plan['topics'] && ($plan['hidden'] || ($describing && $row['sha'] !== $plan['sha']))) {
                $ids[] = $row['discussion_id'];
            }
        }

        return ['ids' => $ids, 'checked' => count($rows), 'next' => count($rows) < $limit ? null : (int) end($rows)['discussion_id']];
    }

    public function enqueueDrifted(int $after): array
    {
        $found = $this->drifted($after);

        foreach ($found['ids'] as $id) {
            $this->queue->enqueue($id, TrackerQueue::DESCRIBE);
        }

        return $found;
    }

    public function rememberFirstPost(int $discussionId, ?CommentPost $post): void
    {
        if ($post === null || $post->hidden_at !== null || ! empty($post->is_private) || ! $this->client->describeEnabled()
            || ! Discussion::query()->whereVisibleTo($this->posts->viewer())->whereKey($discussionId)->exists()) {
            return;
        }

        [$found] = $this->magnets->found($post);

        if ($found) {
            $this->sent->remember($discussionId, (int) $post->id, array_keys($found));
        }
    }

    public function refreshLimits(): bool
    {
        if ($this->client->limitsStale()) {
            $this->client->ping(null, 6, null);
        }

        return ! $this->client->limitsStale();
    }

    protected function describe(array $plan): array
    {
        $answer = $this->sender->send($plan['topics']);
        $done = ['ok' => false, 'magnets_done' => true];
        $sent = $plan['sent'];

        if ($answer['off']) {
            return $done + ['paused' => true, 'until' => $this->client->describePausedUntil() ?? time() + 600];
        }

        if ($answer['throttled']) {
            return $this->failed($answer, true);
        }

        if (isset($answer['failed'][$plan['discussion_id']])) {
            return $done + ['error' => 'describe: '.$answer['failed'][$plan['discussion_id']], 'status' => $answer['status']];
        }

        if ($this->sender->record($plan, $answer['results'])) {
            return $done + ['error' => 'describe: error'];
        }

        [$waiting] = DescribeSender::waiting(array_filter($answer['results'], fn (array $result): bool => $result['discussion_id'] === $plan['discussion_id'])) + [null];

        if ($waiting === null) {
            return ['ok' => true];
        }

        $askedBefore = $sent !== null && $sent['sha'] === null && time() - (int) $sent['sent_at'] > self::ASK_AGAIN;

        return $done + ['error' => 'describe: '.$waiting['status'], 'give_up' => $askedBefore ? 1 : 8];
    }

    protected function failed(array $answer, bool $magnetsDone): array
    {
        $out = ['ok' => false, 'magnets_done' => $magnetsDone];

        return TrackerWhitelistClient::throttled($answer) || ! empty($answer['throttled'])
            ? $out + ['throttled' => true, 'retry_after' => (int) ($answer['retry_after'] ?? 60)]
            : $out + ['error' => (string) ($answer['error'] ?? 'tracker_error'), 'status' => (int) ($answer['status'] ?? 0)];
    }
}
