<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\DescribeSender;
use TryHackX\HomepageBlocks\Service\ForumScan;
use TryHackX\HomepageBlocks\Service\ScanProgress;
use TryHackX\HomepageBlocks\Service\SentTopics;
use TryHackX\HomepageBlocks\Service\TopicSync;
use TryHackX\HomepageBlocks\Service\TrackerSync;
use TryHackX\HomepageBlocks\Service\VisiblePosts;

class WhitelistScanController implements RequestHandlerInterface
{
    public const BUSY_SEC = 5;

    public function __construct(
        protected ForumScan $scan,
        protected VisiblePosts $posts,
        protected TopicSync $topics,
        protected TrackerWhitelistClient $client,
        protected Store $store,
        protected SentTopics $sent,
        protected ScanProgress $progress,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();
        if (!$this->client->isConfigured()) {
            return new JsonResponse(['error' => 'not_configured'], 422);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $cursor = max(0, (int) ($body['cursor'] ?? 0));
        $mode = in_array($body['mode'] ?? null, ['describe', 'withdraw', 'check'], true) ? $body['mode'] : 'magnets';
        $onlyDeclined = ($body['only'] ?? null) === 'declined';
        if ($mode === 'describe' && !$this->client->describeEnabled()) {
            return new JsonResponse(['error' => 'describe_disabled'], 422);
        }
        if ($mode === 'withdraw' && $this->client->describeEnabled()) {
            return new JsonResponse(['error' => 'describe_enabled'], 422);
        }
        if (in_array($mode, ['withdraw', 'check'], true) && !$this->client->inCooldown()) $this->topics->refreshLimits();
        if ($cooldown = $this->client->cooldown()) {
            return new JsonResponse(['error' => 'cooldown', 'retry_after' => $cooldown['retry_after'], 'reason' => $cooldown['reason'], 'last_error' => $this->client->lastError()], 503);
        }
        if ($mode === 'withdraw' && $this->client->describeLimits()['withdraw'] !== true) {
            return new JsonResponse(['error' => 'withdraw_unsupported'], 422);
        }
        $total = $cursor > 0 ? [] : ['total_posts' => match ($mode) {
            'describe' => $this->posts->count(true, $onlyDeclined),
            'withdraw' => $this->sent->total(true),
            'check' => $this->sent->total(false),
            default => $this->posts->count(),
        }];
        $result = $total + ($this->store->withLock(TrackerSync::LOCK, fn () => match ($mode) {
            'describe' => $this->scan->descriptions($cursor, !empty($body['restore']), $onlyDeclined),
            'withdraw' => $this->scan->withdraw($cursor),
            'check' => $this->scan->check($cursor),
            default => $this->scan->magnets($cursor),
        }, false, null, (int) DescribeSender::BUDGET + 30) ?? ForumScan::batch($cursor, self::BUSY_SEC));
        $result['last_error'] = $this->client->lastError();

        if ($result['ok'] && in_array($mode, ['magnets', 'describe'], true)) {
            $left = $cursor > 0 ? $this->progress->left() : null;
            $this->progress->note($mode, (int) ($result['total_posts'] ?? $left['total'] ?? 0), (int) ($left['processed'] ?? 0) + $result['processed'], $result);
        }

        return new JsonResponse($result);
    }
}
