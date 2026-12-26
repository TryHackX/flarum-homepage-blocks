<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')->whereIn('key', [
            'tryhackx-homepage-blocks.recaptcha_enabled',
            'tryhackx-homepage-blocks.recaptcha_version',
            'tryhackx-homepage-blocks.recaptcha_site_key',
            'tryhackx-homepage-blocks.recaptcha_secret_key',
            'tryhackx-homepage-blocks.recaptcha_on_stats',
            'tryhackx-homepage-blocks.recaptcha_on_external_stats',
            'tryhackx-homepage-blocks.recaptcha_on_search',
            'tryhackx-homepage-blocks.recaptcha_v3_threshold',
            'tryhackx-homepage-blocks.recaptcha_points_enforcement',
        ])->delete();
    },

    'down' => function (Builder $schema) {
    },
];
