<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('homepage_magnets', function (Blueprint $table) {
    $table->char('hash', 40);
    $table->unsignedInteger('post_id')->index();
    $table->unsignedInteger('discussion_id')->index();

    $table->primary(['hash', 'post_id']);
    $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
});
