<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Service\ForumStats;
use TryHackX\HomepageBlocks\Service\TrackerStats;

class TrackerStatsController implements RequestHandlerInterface
{
    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected ForumStats $forum,
        protected TrackerStats $tracker
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $allowed = RequestUtil::getActor($request)->hasPermission('viewForum');

        if (($request->getQueryParams()['source'] ?? null) === 'external') {
            return new JsonResponse($allowed ? $this->tracker->get() : ['external' => null]);
        }

        return new JsonResponse(['data' => $allowed && $this->settings->get('tryhackx-homepage-blocks.stats_enabled') ? $this->forum->get() : null]);
    }
}
