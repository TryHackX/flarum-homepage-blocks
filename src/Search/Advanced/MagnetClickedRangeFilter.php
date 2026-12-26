<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Service\MagnetClicks;

class MagnetClickedRangeFilter extends AbstractDateRangeFilter
{
    public function __construct(AdvancedSettings $adv, protected MagnetClicks $clicks)
    {
        parent::__construct($adv);
    }

    public function getFilterKey(): string
    {
        return 'clickedRange';
    }

    protected function id(): string
    {
        return 'clicked';
    }

    protected function column(): string
    {
        return 'last_click';
    }

    protected function apply(Builder $query, mixed $prepared): void
    {
        $query->whereIn('discussions.id', $this->clicks->topics(function ($topics) use ($prepared): void {
            foreach (['min' => '>=', 'max' => '<='] as $side => $sign) {
                if ($prepared->$side !== null) {
                    $topics->havingRaw("max(last_click) $sign ?", [Carbon::createFromTimestamp((int) $prepared->$side, 'UTC')->format('Y-m-d H:i:s')]);
                }
            }
        }));
    }
}
