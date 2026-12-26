<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Advanced\TagLists;
use TryHackX\HomepageBlocks\Concerns\BuildsGuardResponse;
use TryHackX\HomepageBlocks\Search\FacetCounter;
use TryHackX\HomepageBlocks\Security\RateLimiter;

class FacetsController implements RequestHandlerInterface
{
    use BuildsGuardResponse;

    public function __construct(
        protected FacetCounter $facets,
        protected RateLimiter $limiter,
        protected AdvancedSettings $adv,
        protected TagLists $lists
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $filters = FacetCounter::normaliseFilters($params['filter'] ?? []);

        $result = FacetCounter::isHeavy($filters)
            ? $this->limiter->verifySearch($request, $params['filter'] ?? null)
            : (FacetCounter::isCacheable($filters) ? ['ok' => true] : $this->limiter->verifyCount($request));
        if ($error = $this->guardError($result)) {
            return $error;
        }

        $picked = [];

        foreach ($this->lists->keys() as $key) {
            $picked[$key] = FacetCounter::normaliseSlug($params[$key] ?? null);
        }

        return new JsonResponse($this->facets->count(RequestUtil::getActor($request), $filters, $picked, $this->adv->filterEnabled('type'), $this->adv->choices()));
    }
}
