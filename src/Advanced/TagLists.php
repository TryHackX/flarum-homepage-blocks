<?php

namespace TryHackX\HomepageBlocks\Advanced;

use Flarum\Settings\SettingsRepositoryInterface;

class TagLists
{
    public const SETTING = 'tryhackx-homepage-blocks.tag_groups';
    public const MOST = 8;
    public const FIXED = ['category', 'resolution'];

    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    /**
     * @return array<int, array{key: string, name: string, tags: array<int, int>}>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ((array) json_decode((string) $this->settings->get(self::SETTING), true) as $group) {
            $name = is_array($group) ? mb_substr(trim((string) ($group['name'] ?? '')), 0, 60) : '';
            $tags = is_array($group) ? array_values(array_unique(array_filter(array_map('intval', (array) ($group['tags'] ?? []))))) : [];

            if ($name !== '' && $tags && count($groups) < self::MOST) {
                $groups[] = ['key' => 'g'.(count($groups) + 1), 'name' => $name, 'tags' => $tags];
            }
        }

        return $groups;
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return [...self::FIXED, ...array_column($this->groups(), 'key')];
    }
}
