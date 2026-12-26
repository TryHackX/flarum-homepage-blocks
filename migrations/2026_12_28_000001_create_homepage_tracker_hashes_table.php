<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('homepage_tracker_hashes', function (Blueprint $table) {
    $table->char('hash', 40)->primary();
    $table->unsignedInteger('discussion_id')->index();
    $table->unsignedInteger('post_id')->nullable();
    $table->string('state', 16)->index();
    $table->string('detail', 100)->nullable();
    $table->string('note', 500)->nullable();
    $table->dateTime('at')->index();
    $table->dateTime('checked_at')->nullable();
    $table->dateTime('asked_at')->nullable();
});
