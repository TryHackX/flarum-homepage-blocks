<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Service\MagnetClicks;

abstract class AbstractMagnetClicksFilter extends AbstractAdvancedFilter
{
    public function __construct(AdvancedSettings $adv, protected MagnetClicks $clicks)
    {
        parent::__construct($adv);
    }

    abstract protected function metric(): string;

    protected function prepare(string $value): ?Range
    {
        return Range::parse($value, fn (string $side): ?float => Range::number($side))?->clamp(0, 4_294_967_295);
    }

    protected function apply(Builder $query, mixed $prepared): void
    {
        $min = $prepared->min === null ? 0 : (int) ceil($prepared->min);
        $max = $prepared->max === null ? null : (int) floor($prepared->max);
        $metric = $this->metric();

        if ($min > 0) {
            $query->whereIn('discussions.id', $this->clicks->topics(fn ($topics) => $topics->havingRaw("$metric >= ?", [$min])->when($max !== null, fn ($topics) => $topics->havingRaw("$metric <= ?", [$max]))));
        } elseif ($max !== null) {
            $query->whereNotIn('discussions.id', $this->clicks->topics(fn ($topics) => $topics->havingRaw("$metric > ?", [$max])));
        }
    }
}
