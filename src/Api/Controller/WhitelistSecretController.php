<?php

namespace TryHackX\HomepageBlocks\Api\Controller;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\TrackerSync;

class WhitelistSecretController implements RequestHandlerInterface
{
    private const KEY_ID = 'tryhackx-homepage-blocks.whitelist_api_key_id';

    public function __construct(protected SettingsRepositoryInterface $settings) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();
        $body = (array) ($request->getParsedBody() ?? []);
        $key = 'tryhackx-homepage-blocks.whitelist_api_secret';
        if (!empty($body['clear'])) {
            $this->settings->set($key, '');
            return new JsonResponse(['ok' => true, 'set' => false]);
        }
        $secret = is_string($body['secret'] ?? null) ? trim($body['secret']) : '';
        $sentId = is_string($body['key_id'] ?? null) ? trim($body['key_id']) : null;
        $keyId = $sentId ?? trim((string) $this->settings->get(self::KEY_ID));
        if (preg_match(TrackerWhitelistClient::TOKEN_RE, $secret, $m)) {
            [, $keyId, $secret] = $m;
        } elseif (!preg_match(TrackerWhitelistClient::SECRET_RE, $secret)) {
            return new JsonResponse(['ok' => false, 'error' => 'invalid_secret'], 422);
        }
        if ($keyId === '' && $sentId !== null) {
            return new JsonResponse(['ok' => false, 'error' => 'missing_key_id'], 422);
        }
        if ($keyId !== '' && !preg_match(TrackerWhitelistClient::KEY_ID_RE, $keyId)) {
            return new JsonResponse(['ok' => false, 'error' => 'invalid_key_id'], 422);
        }
        $url = is_string($body['api_url'] ?? null) ? trim($body['api_url']) : (string) $this->settings->get('tryhackx-homepage-blocks.whitelist_api_url');
        $host = TrackerWhitelistClient::hostOf($url);
        $this->settings->set($key, '');
        $this->settings->set(self::KEY_ID, strtolower($keyId));
        $this->settings->set($key, strtolower($secret) . ($host !== null ? '@' . $host : ''));
        $this->settings->set(TrackerSync::CONSENT_SENT, '');

        return new JsonResponse(['ok' => true, 'set' => true, 'key_id' => strtolower($keyId)]);
    }
}
