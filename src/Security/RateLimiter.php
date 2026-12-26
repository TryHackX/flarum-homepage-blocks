<?php

namespace TryHackX\HomepageBlocks\Security;

use Flarum\Http\RequestUtil;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\HomepageBlocks\Cache\StoreUnavailable;
use TryHackX\HomepageBlocks\Search\FacetCounter;

class RateLimiter
{
    public const COUNT_COST = 1.0;

    public function __construct(protected PointsManager $points)
    {
    }

    /**
     * @return array{ok: bool, balance?: float, retry_after?: int}
     */
    public function verifySearch(ServerRequestInterface $request, mixed $filter): array
    {
        $search = $this->points->isEnabled() ? FacetCounter::heavyKey($filter) : null;

        return $search === null ? ['ok' => true] : $this->spend($request, $this->points->getCost(RequestUtil::getActor($request)->isGuest()), $search, true);
    }

    /**
     * @return array{ok: bool, balance?: float, retry_after?: int}
     */
    public function verifyCount(ServerRequestInterface $request): array
    {
        return $this->points->isEnabled() ? $this->spend($request, self::COUNT_COST, null, false) : ['ok' => true];
    }

    protected function spend(ServerRequestInterface $request, float $cost, ?string $search, bool $mayBlock): array
    {
        try {
            return $this->points->spend($this->points->getIp($request), $cost, $search, $mayBlock);
        } catch (StoreUnavailable) {
            return ['ok' => true];
        }
    }
}
