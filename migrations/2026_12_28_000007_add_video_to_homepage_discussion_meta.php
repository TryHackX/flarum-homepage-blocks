<?php

use Flarum\Database\Migration;

return Migration::addColumns('homepage_discussion_meta', [
    'video' => ['string', 'length' => 8, 'nullable' => true, 'index' => true],
]);
