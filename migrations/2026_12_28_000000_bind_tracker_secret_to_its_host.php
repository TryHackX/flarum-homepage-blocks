<?php

use Illuminate\Database\Schema\Builder;

$secret = fn (Builder $schema) => $schema->getConnection()->table('settings')->where('key', 'tryhackx-homepage-blocks.whitelist_api_secret');

return [
    'up' => function (Builder $schema) use ($secret) {
        $value = trim((string) $secret($schema)->value('value'));
        $url = (string) $schema->getConnection()->table('settings')->where('key', 'tryhackx-homepage-blocks.whitelist_api_url')->value('value');
        $host = parse_url(trim($url), PHP_URL_HOST);
        if ($value !== '' && ! str_contains($value, '@') && is_string($host)) {
            $secret($schema)->update(['value' => $value . '@' . strtolower(trim($host, '[]'))]);
        }
    },
    'down' => function (Builder $schema) use ($secret) {
        $value = (string) $secret($schema)->value('value');
        if (str_contains($value, '@')) {
            $secret($schema)->update(['value' => strstr($value, '@', true)]);
        }
    },
];
