<?php

namespace TryHackX\HomepageBlocks\Concerns;

use Psr\Http\Message\ServerRequestInterface;

trait ResolvesClientIp
{
    protected function getClientIp(ServerRequestInterface $request): string
    {
        $ip = $request->getAttribute('ipAddress');
        if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }

        $remote = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }

    protected function network(string $ip): string
    {
        $raw = @inet_pton($ip);
        if ($raw === false || strlen($raw) === 4) {
            return $ip;
        }
        if (str_starts_with($raw, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($raw, 12));
        }

        return (string) inet_ntop(substr($raw, 0, 8) . str_repeat("\0", 8));
    }
}
