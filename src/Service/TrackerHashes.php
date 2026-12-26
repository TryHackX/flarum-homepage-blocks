<?php

namespace TryHackX\HomepageBlocks\Service;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;

final class TrackerHashes
{
    public const TABLE = 'homepage_tracker_hashes';
    public const OK = 'ok';
    public const REMOVED = 'removed';
    public const PROBLEMS = ['banned', 'invalid', 'pending', 'rejected', 'failed', 'unknown', self::REMOVED];
    public const WAITING = ['pending', 'rejected', 'failed', 'unknown', 'banned'];
    public const KEEP_DAYS = 30;

    private const CHECK_AFTER = 21600;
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
        $rows = $this->db->table(self::TABLE)->select('state', $this->db->raw('COUNT(*) as n'))->groupBy('state')->pluck('n', 'state');

        return array_map(fn (string $state): int => (int) ($rows[$state] ?? 0), array_combine(self::PROBLEMS, self::PROBLEMS));
    }

    /**
     * @return array<int, object>
     */
    public function latest(int $limit, ?string $state = null): array
    {
        return $this->db->table(self::TABLE)->whereIn('state', $state === null ? self::PROBLEMS : [$state])->orderByDesc('at')->orderBy('hash')->limit($limit)->get()->all();
    }

    public function prune(): void
    {
        $this->db->table(self::TABLE)->whereIn('state', [self::REMOVED, 'invalid'])->where('at', '<', Carbon::now()->subDays(self::KEEP_DAYS))->delete();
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
