<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('homepage_tracker_topics', fn (Blueprint $table) => $table->mediumText('hashes')->change());
    },
    'down' => function (Builder $schema) {
    },
];
