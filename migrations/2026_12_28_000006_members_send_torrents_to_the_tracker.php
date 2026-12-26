<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

return Migration::addPermissions([
    'tryhackx-homepage-blocks.trackerSubmit' => Group::MEMBER_ID,
    'tryhackx-homepage-blocks.correctData' => Group::MODERATOR_ID,
]);
