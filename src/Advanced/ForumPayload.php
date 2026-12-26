<?php

namespace TryHackX\HomepageBlocks\Advanced;

class ForumPayload
{
    public function __construct(private AdvancedSettings $adv)
    {
    }

    public function __invoke(mixed $value): ?array
    {
        return $this->adv->forumPayload();
    }
}
