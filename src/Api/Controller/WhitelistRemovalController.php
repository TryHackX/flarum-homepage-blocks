<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\MagnetExtractor;
use TryHackX\HomepageBlocks\Service\TrackerHashes;

class WhitelistRemovalController implements RequestHandlerInterface
{
    public function __construct(protected TrackerWhitelistClient $client, protected TrackerHashes $hashes)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $body = (array) $request->getParsedBody();
        $hash = MagnetExtractor::normalizeHash(is_string($body['hash'] ?? null) ? $body['hash'] : '');
        $row = $hash === null ? null : $this->hashes->find($hash);

        if ($row === null || $row->state !== TrackerHashes::REMOVED || $row->detail === TrackerHashes::ELSEWHERE) {
            return new JsonResponse(['ok' => false, 'error' => 'not_found'], 404);
        }

        $answer = $this->client->askForRemoval($hash, mb_substr(trim((string) ($body['reason'] ?? '')), 0, 300));

        if (! $answer['ok']) {
            return new JsonResponse(['ok' => false, 'error' => $answer['status'] === 404 ? 'unsupported' : $answer['error'], 'last_error' => $this->client->lastError()], 422);
        }

        $this->hashes->asked($hash);

        return new JsonResponse(['ok' => true]);
    }
}
