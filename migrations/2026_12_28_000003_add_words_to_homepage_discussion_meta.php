<?php

use Flarum\Database\Migration;

return Migration::addColumns('homepage_discussion_meta', [
    'quality' => ['string', 'length' => 8, 'nullable' => true, 'index' => true],
    'source' => ['string', 'length' => 8, 'nullable' => true, 'index' => true],
    'language' => ['string', 'length' => 60, 'nullable' => true],
]);
