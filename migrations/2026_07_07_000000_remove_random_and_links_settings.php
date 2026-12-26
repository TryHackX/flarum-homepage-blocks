<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')->whereIn('key', [
            'tryhackx-homepage-blocks.random_buttons',
            'tryhackx-homepage-blocks.recaptcha_on_random',
            'tryhackx-homepage-blocks.recaptcha_points_cost_random',
            'tryhackx-homepage-blocks.custom_links',
            'tryhackx-homepage-blocks.custom_links_title',
            'tryhackx-homepage-blocks.custom_links_css',
        ])->delete();
    },

    'down' => function (Builder $schema) {
    },
];
