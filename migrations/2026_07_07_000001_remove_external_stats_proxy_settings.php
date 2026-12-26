<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')->whereIn('key', [
            'tryhackx-homepage-blocks.external_stats_mode',
            'tryhackx-homepage-blocks.external_stats_url',
        ])->delete();
    },

    'down' => function (Builder $schema) {
    },
];
