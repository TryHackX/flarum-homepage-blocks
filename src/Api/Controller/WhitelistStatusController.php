<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Flarum\Post\Post;
use Illuminate\Support\Carbon;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\PostSource;
use TryHackX\HomepageBlocks\Service\ScanProgress;
use TryHackX\HomepageBlocks\Service\SentTopics;
use TryHackX\HomepageBlocks\Service\TrackerHashes;
use TryHackX\HomepageBlocks\Service\TrackerHealth;
use TryHackX\HomepageBlocks\Service\TrackerQueue;
use TryHackX\HomepageBlocks\Service\TrackerSync;

class WhitelistStatusController implements RequestHandlerInterface
{
    public const PROBLEMS = 20;
    public const REMOVED = 500;

    public function __construct(
        protected TrackerWhitelistClient $client,
        protected TrackerQueue $queue,
        protected SentTopics $sent,
        protected TrackerSync $sync,
        protected PostSource $source,
        protected TrackerHashes $hashes,
        protected ScanProgress $progress,
        protected TrackerHealth $health,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();
        $limits = $this->client->describeLimits();
        $removed = ($request->getQueryParams()['hashes'] ?? null) === 'removed';
        $this->sync->schedule(false);
        return new JsonResponse([
            'enabled' => $this->client->isEnabled(),
            'describe' => [
                'enabled' => $this->client->describeEnabled(),
                'paused_until' => $this->client->describePausedUntil(),
                'withdraw' => $limits['withdraw'],
            ],
            'topics' => $this->sent->counts(),
            'queue' => $this->queue->stats(),
            'problems' => $this->problems(),
            'problem' => $this->client->problem(),
            'hashes' => ['counts' => $this->hashes->counts(), 'latest' => $this->latestHashes($removed ? self::REMOVED : self::PROBLEMS, $removed ? 'removed' : null)],
            'consent' => ['wanted' => $this->sync->consentWanted(), 'confirmed' => $this->sync->consentConfirmed()],
            'cooldown' => $this->client->cooldown(),
            'last_error' => $this->client->lastError(),
            'scan' => $this->progress->left(),
            'trouble' => $this->health->trouble(),
        ]);
    }

    private function latestHashes(int $limit, ?string $state): array
    {
        $rows = $this->hashes->latest($limit, $state);
        $still = [];
        foreach (array_chunk(array_column(array_filter($rows, fn ($row) => $row->state === 'removed'), 'hash'), 50) as $hashes) {
            $posts = Post::query()->where('type', 'comment')->whereNull('hidden_at')->whereHas('discussion', fn ($q) => $q->whereNull('hidden_at'))
                ->where(function ($q) use ($hashes) {
                    foreach ($hashes as $hash) $q->orWhere('content', 'like', '%' . $hash . '%');
                })->pluck('content');
            foreach ($posts as $content) {
                foreach ($hashes as $hash) if (stripos($content, $hash) !== false) $still[$hash] = true;
            }
        }
        $rows = array_filter($rows, fn ($row) => $row->state !== 'removed' || !isset($still[$row->hash]));
        $discussions = Discussion::query()->whereIn('id', array_column($rows, 'discussion_id'))->get(['id', 'title', 'slug'])->keyBy('id');

        return array_values(array_map(fn ($row) => [
            'hash' => $row->hash, 'state' => $row->state, 'detail' => $row->detail, 'note' => $row->note, 'asked' => $row->asked_at !== null, 'at' => Carbon::parse($row->at)->getTimestamp(), 'discussion_id' => (int) $row->discussion_id,
            'title' => $discussions->get($row->discussion_id)?->title, 'url' => ($d = $discussions->get($row->discussion_id)) ? $this->source->link($d->id, $d->slug) : null,
        ], $rows));
    }

    private function problems(): array
    {
        $out = [];
        foreach ($this->queue->failing(self::PROBLEMS) as $row) {
            $out[(int) $row->discussion_id] = [
                'discussion_id' => (int) $row->discussion_id,
                'status' => 'failed',
                'detail' => $row->last_error,
                'at' => $row->updated_at !== null ? Carbon::parse($row->updated_at)->getTimestamp() : null,
                'attempts' => (int) $row->attempts,
                'next_at' => Carbon::parse($row->next_at)->getTimestamp(),
            ];
        }
        foreach ($this->sent->problems(self::PROBLEMS) as $row) {
            $out[$row['discussion_id']] ??= [
                'discussion_id' => $row['discussion_id'],
                'status' => $row['status'],
                'detail' => $row['detail'],
                'at' => $row['sent_at'],
                'attempts' => 0,
                'next_at' => null,
            ];
        }
        usort($out, fn ($a, $b) => ($b['at'] ?? 0) <=> ($a['at'] ?? 0));
        $out = array_slice($out, 0, self::PROBLEMS);
        $discussions = $out ? Discussion::query()->whereIn('id', array_column($out, 'discussion_id'))->get(['id', 'title', 'slug'])->keyBy('id') : collect();
        return array_map(function (array $problem) use ($discussions) {
            $discussion = $discussions->get($problem['discussion_id']);
            return $problem + ['title' => $discussion?->title, 'url' => $discussion !== null ? $this->source->link($discussion->id, $discussion->slug) : null];
        }, $out);
    }
}
