<?php

namespace TryHackX\HomepageBlocks\Service;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Collection;

class SubmitRight
{
    public const PERMISSION = 'tryhackx-homepage-blocks.trackerSubmit';

    /**
     * @var array<int, bool>
     */
    protected array $known = [];

    public function has(?int $userId): bool
    {
        return $this->known[(int) $userId] ??= ($userId ? User::query()->find($userId) ?? static::member() : static::member())->hasPermission(self::PERMISSION);
    }

    public static function member(): User
    {
        $member = new User();
        $member->id = 0;
        $member->is_email_confirmed = true;
        $member->setRelation('groups', new Collection());

        return $member;
    }
}
