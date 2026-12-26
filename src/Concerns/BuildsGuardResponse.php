<?php

namespace TryHackX\HomepageBlocks\Concerns;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

trait BuildsGuardResponse
{
    protected function guardError(array $result): ?ResponseInterface
    {
        if ($result['ok']) {
            return null;
        }
        $retry = max(1, (int) ($result['retry_after'] ?? 1));

        return new JsonResponse(['error' => 'rate_limited', 'blocked' => true, 'retry_after' => $retry], 429, ['Retry-After' => (string) $retry]);
    }
}
