<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')->whereIn('key', [
            'tryhackx-homepage-blocks.recaptcha_skip_authenticated',
        ])->delete();
    },

    'down' => function (Builder $schema) {
    },
];
