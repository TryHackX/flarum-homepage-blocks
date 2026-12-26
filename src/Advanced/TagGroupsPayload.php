<?php

namespace TryHackX\HomepageBlocks\Advanced;

class TagGroupsPayload
{
    public function __construct(protected TagLists $lists)
    {
    }

    public function __invoke(): array
    {
        return $this->lists->groups();
    }
}
