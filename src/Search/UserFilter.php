<?php

namespace TryHackX\HomepageBlocks\Search;

use Flarum\Extension\ExtensionManager;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

class UserFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function __construct(protected ExtensionManager $extensions)
    {
    }

    public function getFilterKey(): string
    {
        return 'user';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $value = trim($this->asString($value));

        if (LikeContains::tooShort($value)) {
            return;
        }

        $state->getQuery()->whereExists(function ($q) use ($value, $negate) {
            $q->from('users')
              ->whereColumn('users.id', 'discussions.user_id');
            if (! $this->extensions->isEnabled('flarum-nicknames')) {
                LikeContains::where($q, 'users.username', $value, $negate);
            } elseif ($negate) {
                LikeContains::where($q, 'users.username', $value, true);
                $q->where(fn ($n) => $n->whereNull('users.nickname')->orWhere(fn ($o) => LikeContains::where($o, 'users.nickname', $value, true)));
            } else {
                $q->where(fn ($n) => $n->where(fn ($o) => LikeContains::where($o, 'users.username', $value))->orWhere(fn ($o) => LikeContains::where($o, 'users.nickname', $value)));
            }
        });
    }
}
