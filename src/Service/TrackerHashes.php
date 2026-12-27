<?php

namespace TryHackX\HomepageBlocks\Service;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

final class TrackerHashes
{
    public const TABLE = 'homepage_tracker_hashes';
    public const OK = 'ok';
    public const REMOVED = 'removed';
    public const ELSEWHERE = 'elsewhere';
    public const PROBLEMS = ['banned', 'invalid', 'pending', 'rejected', 'failed', 'unknown', self::REMOVED];
    public const WAITING = ['pending', 'rejected', 'failed', 'unknown', 'banned'];
    public const KEEP_DAYS = 30;

    private const CHECK_AFTER = 21600;
    private const LOOKED_FOR_AT_ONCE = 50;
    private const ANSWERS = ['added' => self::OK, 'exists' => self::OK, 'live' => self::OK, 'pending' => 'pending', 'rejected' => 'rejected', 'failed' => 'failed', 'banned' => 'banned', 'invalid' => 'invalid', 'unknown' => 'unknown'];
    private const COLUMNS = ['discussion_id', 'post_id', 'state', 'detail', 'note', 'at', 'checked_at', 'asked_at'];

    public function __construct(private ConnectionInterface $db)
    {
    }

    /**
     * @param array<string, array<string, mixed>> $items what was sent, by hash
     * @param array<int, array<string, mixed>> $results
     */
    public function answered(array $items, array $results): void
    {
        $hashes = array_map('strval', array_keys($items));
        $known = [];

        foreach (array_chunk($hashes, 500) as $chunk) {
            $known += $this->db->table(self::TABLE)->whereIn('hash', $chunk)->pluck('state', 'hash')->all();
        }

        $rows = [];

        foreach ($results as $i => $result) {
            $hash = $hashes[$result['index'] ?? $i] ?? null;
            $state = self::ANSWERS[$result['status'] ?? ''] ?? null;

            if ($hash === null || $state === null || (($result['status'] ?? null) === 'exists' && in_array($known[$hash] ?? null, self::WAITING, true))) {
                continue;
            }

            $ref = $items[$hash]['ref'] ?? [];
            $rows[$hash] = $this->row($hash, (int) ($ref['discussion_id'] ?? 0), (int) ($ref['post_id'] ?? 0), $state, $state === 'invalid' ? (string) ($result['error'] ?? '') : null);
        }

        $this->write(array_values($rows));
    }

    /**
     * @param array<int, string> $hashes
     */
    public function removed(int $discussionId, ?int $postId, array $hashes): void
    {
        foreach (array_chunk(array_values($hashes), 200) as $chunk) {
            $refused = $this->db->table(self::TABLE)->whereIn('hash', $chunk)->whereIn('state', ['banned', 'invalid', 'rejected'])->pluck('hash')->all();
            $this->db->table(self::TABLE)->whereIn('hash', $refused)->delete();
            $this->write(array_map(fn (string $hash): array => $this->row($hash, $discussionId, (int) $postId, self::REMOVED), array_values(array_diff($chunk, $refused))));
        }
    }

    /**
     * @param float $until when to stop, the rest waits for the next call
     */
    public function lookForRemoved(float $until): void
    {
        while (microtime(true) < $until && ($rows = $this->unchecked()->orderBy('at')->limit(self::LOOKED_FOR_AT_ONCE)->get(['hash', 'post_id', 'at']))->isNotEmpty()) {
            $shown = $this->shownInPosts($rows->pluck('hash')->all());
            [$elsewhere, $gone] = $rows->partition(fn (object $row): bool => isset($shown[$row->hash]));

            $this->settle($elsewhere, self::ELSEWHERE);
            $this->settle($gone, null);
        }
    }

    public function waitingToBeLookedFor(): int
    {
        return $this->unchecked()->count();
    }

    /**
     * @return array<int, string> hashes whose fate on the tracker may have changed
     */
    public function toCheck(int $limit): array
    {
        return $this->db->table(self::TABLE)->whereIn('state', self::WAITING)
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', Carbon::now()->subSeconds(self::CHECK_AFTER)))
            ->orderBy('checked_at')->limit($limit)->pluck('hash')->all();
    }

    /**
     * @param array<int, array<string, mixed>> $results
     */
    public function checked(array $results): void
    {
        foreach ($results as $result) {
            $state = self::ANSWERS[$result['status'] ?? ''] ?? null;

            if ($state !== null && is_string($result['hash'] ?? null)) {
                $this->db->table(self::TABLE)->where('hash', $result['hash'])->where('state', '!=', self::REMOVED)->update([
                    'state' => $state,
                    'note' => is_string($result['review_note'] ?? null) ? mb_substr($result['review_note'], 0, 500) : null,
                    'checked_at' => Carbon::now(),
                ]);
            }
        }
    }

    public function asked(string $hash): void
    {
        $this->db->table(self::TABLE)->where('hash', $hash)->update(['asked_at' => Carbon::now()]);
    }

    public function find(string $hash): ?object
    {
        return $this->db->table(self::TABLE)->where('hash', $hash)->first();
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        $rows = $this->listed()->select('state', $this->db->raw('COUNT(*) as n'))->groupBy('state')->pluck('n', 'state');

        return array_map(fn (string $state): int => (int) ($rows[$state] ?? 0), array_combine(self::PROBLEMS, self::PROBLEMS));
    }

    /**
     * @return array<int, object>
     */
    public function latest(int $limit, ?string $state = null): array
    {
        return $this->listed()->whereIn('state', $state === null ? self::PROBLEMS : [$state])->orderByDesc('at')->orderBy('hash')->limit($limit)->get()->all();
    }

    public function prune(): void
    {
        $this->db->table(self::TABLE)->whereIn('state', [self::REMOVED, 'invalid'])->where('at', '<', Carbon::now()->subDays(self::KEEP_DAYS))->delete();
    }

    private function unchecked(): Builder
    {
        return $this->db->table(self::TABLE)->where('state', self::REMOVED)->whereNull('checked_at');
    }

    /**
     * @param Collection<int, object> $rows left alone when another post has lost the same hash in the meantime
     */
    private function settle(Collection $rows, ?string $detail): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $this->unchecked()->where(function ($query) use ($rows) {
            foreach ($rows as $row) {
                $query->orWhere(fn ($same) => $same->where('hash', $row->hash)->where('post_id', $row->post_id)->where('at', $row->at));
            }
        })->update(['checked_at' => Carbon::now(), 'detail' => $detail]);
    }

    private function listed(): Builder
    {
        return $this->db->table(self::TABLE)->where(fn ($query) => $query->where('state', '!=', self::REMOVED)
            ->orWhere(fn ($removed) => $removed->whereNotNull('checked_at')->whereNull('detail')));
    }

    /**
     * @param array<int, string> $hashes
     * @return array<string, true> those that a post nobody has hidden still has
     */
    private function shownInPosts(array $hashes): array
    {
        $contents = $this->db->table('posts')
            ->join('discussions', 'discussions.id', '=', 'posts.discussion_id')
            ->where('posts.type', 'comment')->whereNull('posts.hidden_at')->whereNull('discussions.hidden_at')
            ->where(function ($query) use ($hashes) {
                foreach ($hashes as $hash) {
                    $query->orWhere('posts.content', 'like', '%'.$hash.'%');
                }
            })
            ->pluck('posts.content');
        $shown = [];

        foreach ($contents as $content) {
            foreach ($hashes as $hash) {
                if (stripos($content, $hash) !== false) {
                    $shown[$hash] = true;
                }
            }
        }

        return $shown;
    }

    private function write(array $rows): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            $this->db->table(self::TABLE)->upsert($chunk, ['hash'], self::COLUMNS);
        }
    }

    private function row(string $hash, int $discussionId, int $postId, string $state, ?string $detail = null): array
    {
        return [
            'hash' => $hash,
            'discussion_id' => $discussionId,
            'post_id' => $postId ?: null,
            'state' => $state,
            'detail' => $detail !== null ? mb_substr($detail, 0, 100) : null,
            'note' => null,
            'at' => Carbon::now(),
            'checked_at' => null,
            'asked_at' => null,
        ];
    }
}
