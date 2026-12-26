<?php

namespace TryHackX\HomepageBlocks\Api\Middleware;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Concerns\BuildsGuardResponse;
use TryHackX\HomepageBlocks\Security\RateLimiter;

class SearchRateLimitMiddleware implements MiddlewareInterface
{
    use BuildsGuardResponse;

    public function __construct(protected RateLimiter $limiter)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->isList($request)) {
            $result = $this->limiter->verifySearch($request, $request->getQueryParams()['filter'] ?? null);
            if (! $result['ok']) {
                return method_exists(RequestUtil::class, 'isInternal') && RequestUtil::isInternal($request)
                    ? new JsonResponse(['links' => (object) [], 'data' => [], 'included' => [], 'meta' => ['rateLimited' => (int) $result['retry_after']]])
                    : $this->guardError($result);
            }
        }

        return $handler->handle($request);
    }

    protected function isList(ServerRequestInterface $request): bool
    {
        return strtoupper($request->getMethod()) === 'GET'
            && ($request->getAttribute('routeName') === 'discussions.index' || preg_match('~(^|/)discussions/?$~', $request->getUri()->getPath()));
    }
}
