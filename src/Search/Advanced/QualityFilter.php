<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Meta\MediaWords;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class QualityFilter extends AbstractAdvancedFilter
{
    public function __construct(AdvancedSettings $adv, protected ConnectionInterface $db)
    {
        parent::__construct($adv);
    }

    public function getFilterKey(): string
    {
        return 'quality';
    }

    protected function id(): string
    {
        return 'quality';
    }

    protected function prepare(string $value): ?string
    {
        $value = strtolower($value);

        return in_array($value, MediaWords::QUALITIES, true) ? $value : null;
    }

    protected function apply(Builder $query, mixed $prepared): void
    {
        $query->whereIn('discussions.id', $this->db->table(MetaIndexer::TABLE)->select('discussion_id')->where('quality', $prepared));
    }
}
