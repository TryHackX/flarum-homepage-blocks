<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\TrackerSync;

class WhitelistTestController implements RequestHandlerInterface
{
    public function __construct(protected TrackerWhitelistClient $client, protected TrackerSync $sync) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();
        $body = (array) ($request->getParsedBody() ?? []);
        $override = [];
        foreach (['api_url', 'api_key_id', 'api_secret'] as $k) {
            $v = isset($body[$k]) && is_string($body[$k]) ? trim($body[$k]) : '';
            if ($v !== '') $override[$k] = $v;
        }
        $r = $this->client->ping($override ?: null);
        $json = $r['json'] ?? [];
        $serverTime = isset($json['server_time']) ? (int) $json['server_time'] : null;
        $describe = in_array($json['describe'] ?? null, ['off', 'queue', 'publish'], true) ? $json['describe'] : null;
        if ($r['ok'] && $describe !== null && $describe !== 'off' && $this->client->sameAsSaved($override ?: null)) $this->client->resumeDescribe();
        $images = in_array($json['images'] ?? null, ['copy', 'off', 'no_consent'], true) ? $json['images'] : null;
        $imageDomains = $images !== null && is_array($json['image_domains'] ?? null) ? array_values(array_filter($json['image_domains'], 'is_string')) : [];
        $this->sync->schedule(false);
        return new JsonResponse([
            'ok' => (bool) $r['ok'],
            'http_status' => (int) $r['status'],
            'error' => $r['error'],
            'server_time' => $serverTime,
            'skew_seconds' => $serverTime !== null ? $serverTime - time() : null,
            'mode' => $json['mode'] ?? null,
            'whitelist_count' => isset($json['whitelist_count']) ? (int) $json['whitelist_count'] : null,
            'client' => $json['client'] ?? null,
            'describe' => $describe,
            'images' => $images,
            'image_domains' => $imageDomains,
            'consent' => ['wanted' => $this->sync->consentWanted(), 'confirmed' => $this->sync->consentConfirmed()],
            'elapsed_ms' => (int) $r['elapsed_ms'],
            'last_error' => $this->client->lastError(),
        ]);
    }
}
