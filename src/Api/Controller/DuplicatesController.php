<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Service\ForumMagnets;
use TryHackX\HomepageBlocks\Service\MagnetExtractor;

class DuplicatesController implements RequestHandlerInterface
{
    public function __construct(protected ForumMagnets $magnets)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $body = (array) $request->getParsedBody();
        $asked = array_filter((array) ($body['hashes'] ?? []), 'is_string');
        $hashes = array_values(array_unique(array_filter(array_map(fn (string $hash): ?string => MagnetExtractor::normalizeHash($hash), array_slice($asked, 0, ForumMagnets::MOST_ASKED)))));

        return new JsonResponse(['data' => $this->magnets->enabled() ? $this->magnets->topicsWith($hashes, $actor, (int) ($body['except'] ?? 0) ?: null) : []]);
    }
}
