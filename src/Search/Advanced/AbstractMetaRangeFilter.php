<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

abstract class AbstractMetaRangeFilter extends AbstractRangeFilter
{
    public function __construct(AdvancedSettings $adv, protected ConnectionInterface $db)
    {
        parent::__construct($adv);
    }

    protected function apply(Builder $query, mixed $prepared): void
    {
        $sub = $this->db->table(MetaIndexer::TABLE)->select('discussion_id');
        $this->constrainRange($sub, $prepared);
        $query->whereIn('discussions.id', $sub);
    }
}
