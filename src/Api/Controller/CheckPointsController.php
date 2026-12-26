<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Concerns\BuildsGuardResponse;
use TryHackX\HomepageBlocks\Security\RateLimiter;

class CheckPointsController implements RequestHandlerInterface
{
    use BuildsGuardResponse;

    public function __construct(protected RateLimiter $limiter)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        if (($query['action'] ?? null) !== 'search') {
            return new JsonResponse(['error' => 'Invalid action'], 400);
        }

        return $this->guardError($this->limiter->verifySearch($request, $query['filter'] ?? null)) ?? new JsonResponse(['ok' => true]);
    }
}
