<?php

namespace TryHackX\HomepageBlocks\Service;

use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class ForumScan
{
    protected const POSTS = 200;
    protected const TOPICS = 50;
    protected const READING = 8.0;
    protected const CALLS = 3;

    public function __construct(
        protected TrackerWhitelistClient $client,
        protected VisiblePosts $posts,
        protected MagnetSender $magnets,
        protected TopicPlanner $planner,
        protected DescribeSender $sender,
        protected TopicSync $sync,
        protected SentTopics $sent,
        protected TrackerQueue $queue
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public static function batch(int $cursor, int $wait = 0): array
    {
        return array_fill_keys(['processed', 'hashes_found', 'skipped_no_tracker', 'skipped_no_right', 'sent', 'added', 'exists', 'banned', 'invalid', 'pending', 'elapsed_ms', 'queued'], 0)
            + ['ok' => true, 'next_cursor' => $cursor, 'last_post_id' => $cursor, 'done' => false, 'error' => null, 'describe' => null, 'wait' => $wait];
    }

    public function magnets(int $cursor): array
    {
        return $this->timed(fn (float $startedAt): array => $this->walk($cursor, self::POSTS, $startedAt));
    }

    public function descriptions(int $cursor, bool $restore = false, bool $onlyDeclined = false): array
    {
        return $this->timed(fn (float $startedAt): array => $this->walk($cursor, self::TOPICS, $startedAt, true, $restore, $onlyDeclined));
    }

    public function check(int $cursor): array
    {
        $found = $this->sync->enqueueDrifted($cursor);

        return ['done' => $found['next'] === null, 'next_cursor' => $found['next'] ?? $cursor, 'processed' => $found['checked'], 'queued' => count($found['ids'])] + self::batch($cursor);
    }

    public function withdraw(int $cursor): array
    {
        $startedAt = microtime(true);
        $limits = $this->client->describeLimits();
        $rows = $this->sent->page($cursor, SentTopics::STALE_LIMIT);
        $plans = [];

        foreach ($rows as $row) {
            if ($row['visible'] && $row['hashes']) {
                $topics = DescriptionPayload::hidden($row['discussion_id'], $row['post_id'], $row['hashes'], false, $limits['hashes']);
                $plans[] = ['discussion_id' => $row['discussion_id'], 'post_id' => $row['post_id'], 'visible' => false, 'sent' => $row, 'topics' => $topics, 'keep' => $row['hashes'], 'sha' => DescriptionPayload::fingerprint($topics)];
            }
        }

        $topics = array_merge(...array_column($plans, 'topics'));
        $answer = $this->sender->send($topics, $startedAt);
        $out = ['failed' => 0, 'describe' => $answer['counters'] + ['off' => $answer['off']]] + self::batch($cursor);
        $sent = 0;

        foreach ($plans as $plan) {
            $sent += count($plan['topics']);

            if ($sent > $answer['sent']) {
                break;
            }

            $out['failed'] += (int) (isset($answer['failed'][$plan['discussion_id']]) || $this->sender->record($plan, $answer['results']));
            $out['next_cursor'] = $plan['discussion_id'];
            $out['processed']++;
        }

        if ($answer['sent'] === count($topics)) {
            $out = ['next_cursor' => $rows ? (int) end($rows)['discussion_id'] : $cursor, 'done' => count($rows) < SentTopics::STALE_LIMIT] + $out;
        }

        return ['wait' => $this->pause($answer)] + $out;
    }

    protected function timed(callable $work): array
    {
        $startedAt = microtime(true);
        $out = $work($startedAt);

        return ['elapsed_ms' => (int) ((microtime(true) - $startedAt) * 1000)] + $out;
    }

    protected function walk(int $cursor, int $size, float $startedAt, bool $onlyFirst = false, bool $restore = false, bool $onlyDeclined = false): array
    {
        $describe = $this->client->describeEnabled();
        $wait = $this->client->paceDelay(self::CALLS);
        $out = self::batch($cursor, $wait);

        if ($wait > 0) {
            return $out;
        }

        if ($describe) {
            $this->sync->refreshLimits();
            $paused = $this->client->describePaused();
            $out['describe'] = DescriptionPayload::tally([]) + ['off' => $paused];
            $describe = ! $paused;
        }

        if ($onlyFirst && ! $describe) {
            return $out;
        }

        $stale = $describe && ! $onlyDeclined ? $this->sent->after($cursor) : [];
        $read = $this->read($cursor, $size, $startedAt, $onlyFirst, $onlyDeclined, count($stale) >= SentTopics::STALE_LIMIT ? (int) end($stale)['post_id'] : null);
        $out = $read['out'] + $out;

        if ($read['items']) {
            $answer = $this->magnets->send($read['items'], (int) max(3, min(15, floor(DescribeSender::BUDGET - (microtime(true) - $startedAt)))));

            if (! $answer['ok']) {
                return $this->notSent($answer, $cursor, $out);
            }

            $out['sent'] = count($read['items']);

            foreach (['added', 'exists', 'banned', 'invalid', 'pending'] as $name) {
                $out[$name] = (int) ($answer['summary'][$name] ?? 0);
            }
        }

        return $describe ? $this->describe($cursor, $startedAt, $read, array_filter($stale, fn (array $row): bool => $row['post_id'] <= $read['through']), $restore, $onlyFirst, $out) : $out;
    }

    /**
     * @param int|null $until last post whose hidden neighbours are known
     */
    protected function read(int $cursor, int $size, float $startedAt, bool $onlyFirst, bool $onlyDeclined, ?int $until): array
    {
        $lastId = $this->posts->lastId($onlyFirst);
        $rows = $this->posts->query($onlyFirst)
            ->select('posts.id', 'posts.number', 'posts.discussion_id', 'posts.user_id', 'posts.created_at', 'posts.edited_at', 'posts.content')
            ->where('posts.id', '>', $cursor)
            ->when($until !== null, fn ($query) => $query->where('posts.id', '<=', $until))
            ->when($onlyDeclined, fn ($query) => $query->whereIn('posts.discussion_id', $this->sent->declined()))
            ->orderBy('posts.id')
            ->limit($size)
            ->get()
            ->load(['discussion' => fn ($query) => $query->select('id', 'slug', 'first_post_id', 'is_private')]);
        $items = $skipped = $first = [];
        $processed = $withoutRight = 0;
        $at = $cursor;
        $stopped = false;

        foreach ($rows as $post) {
            $stopped = microtime(true) - $startedAt > self::READING;
            [$found, $elsewhere, $refused] = $stopped ? [[], [], 0] : $this->magnets->found($post);
            $new = array_diff_key($found, $items);

            if ($stopped || ($processed > 0 && count($items) + count($new) > MagnetSender::MOST_IN_A_CALL)) {
                $stopped = true;

                break;
            }

            $withoutRight += $refused;
            $skipped += $elsewhere;
            $items += $this->magnets->items($post, $new);
            $processed++;
            $at = (int) $post->id;

            if (PostSource::isFirst($post)) {
                $first[(int) $post->discussion_id] = [$post, array_keys($found)];
            }
        }

        $all = ! $stopped && (count($rows) < $size || $at >= $lastId);
        $next = $all && $until !== null ? max($at, $until) : $at;

        return [
            'rows' => $rows->take($processed),
            'items' => $items,
            'first' => $first,
            'through' => $all ? ($until ?? PHP_INT_MAX) : $at,
            'out' => [
                'next_cursor' => $next,
                'last_post_id' => $next,
                'done' => $all && $until === null,
                'processed' => $processed,
                'hashes_found' => count($items),
                'skipped_no_tracker' => count(array_diff_key($skipped, $items)),
                'skipped_no_right' => $withoutRight,
            ],
        ];
    }

    protected function notSent(array $answer, int $cursor, array $out): array
    {
        $again = ['next_cursor' => $cursor, 'last_post_id' => $cursor, 'done' => false, 'processed' => 0, 'hashes_found' => 0, 'skipped_no_tracker' => 0];

        return $again + (TrackerWhitelistClient::throttled($answer) ? ['wait' => max(1, (int) ($answer['retry_after'] ?? 60))] : ['ok' => false, 'error' => $answer['error'] ?? 'tracker_error']) + $out;
    }

    protected function describe(int $cursor, float $startedAt, array $read, array $stale, bool $restore, bool $onlyFirst, array $out): array
    {
        $limits = $this->client->describeLimits();
        $known = $this->sent->many(array_keys($read['first']));
        $first = array_filter($read['first'], fn (array $one, int $id): bool => $one[1] || isset($known[$id]), ARRAY_FILTER_USE_BOTH);
        $read['rows']->whereIn('id', array_map(fn (array $one): int => (int) $one[0]->id, $first))->load('user');
        $plans = [];

        foreach ($first as $id => [$post, $hashes]) {
            $plans[] = $this->planner->plan($id, $post, true, $known[$id] ?? null, $limits, (int) $post->id, $hashes);
        }

        array_push($plans, ...$this->planner->stale(array_filter($stale, fn (array $row): bool => ! isset($first[$row['discussion_id']])), $limits));
        $plans = array_values(array_filter($plans, fn (array $plan): bool => (bool) $plan['topics']));
        usort($plans, fn (array $a, array $b): int => [$a['position'], $a['discussion_id']] <=> [$b['position'], $b['discussion_id']]);
        $topics = $positions = [];

        foreach ($plans as $plan) {
            foreach ($plan['topics'] as $topic) {
                $topics[] = $restore && ! isset($topic['visible']) ? $topic + ['restore' => true] : $topic;
                $positions[] = $plan['position'];
            }
        }

        if (! $topics) {
            return $out;
        }

        $answer = $this->sender->send($topics, $startedAt);
        $out['describe'] = $answer['counters'] + ['off' => $answer['off']];
        $out['queued'] = $this->recordAll($plans, $answer);

        if ($answer['sent'] < count($topics) && (! $answer['off'] || $onlyFirst)) {
            $through = DescriptionPayload::sentThrough($positions, $answer['sent'], $cursor);
            $out = ['next_cursor' => $through, 'last_post_id' => $through, 'done' => false, 'processed' => $read['rows']->filter(fn ($post): bool => (int) $post->id <= $through)->count()] + $out;
        }

        return ['wait' => $this->pause($answer)] + $out;
    }

    /**
     * @return int how many topics have to be sent again
     */
    protected function recordAll(array $plans, array $answer): int
    {
        $sent = $queued = 0;

        foreach ($plans as $plan) {
            $sent += count($plan['topics']);

            if ($sent > $answer['sent']) {
                break;
            }

            $error = $answer['failed'][$plan['discussion_id']] ?? ($this->sender->record($plan, $answer['results']) ? 'error' : null);

            if ($error !== null) {
                $this->queue->defer($plan['discussion_id'], "describe: $error");
                $queued++;
            }
        }

        return $queued;
    }

    protected function pause(array $answer): int
    {
        return $answer['throttled'] ? max(1, (int) ($answer['retry_after'] ?? 60)) : 0;
    }
}
