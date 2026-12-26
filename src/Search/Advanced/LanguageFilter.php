<?php

namespace TryHackX\HomepageBlocks\Search\Advanced;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Meta\MediaWords;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class LanguageFilter extends AbstractAdvancedFilter
{
    public function __construct(AdvancedSettings $adv, protected ConnectionInterface $db)
    {
        parent::__construct($adv);
    }

    public function getFilterKey(): string
    {
        return 'mediaLanguage';
    }

    protected function id(): string
    {
        return 'language';
    }

    protected function prepare(string $value): ?string
    {
        $value = strtolower($value);

        return preg_match(MediaWords::LANGUAGE, $value) === 1 ? $value : null;
    }

    protected function apply(Builder $query, mixed $prepared): void
    {
        $query->whereIn('discussions.id', $this->db->table(MetaIndexer::TABLE)->select('discussion_id')->where('language', 'like', '%,'.$prepared.',%'));
    }
}
