<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')->where('key', 'tryhackx-homepage-blocks.adv_series_tags')->delete();
    },

    'down' => function (Builder $schema) {
    },
];
