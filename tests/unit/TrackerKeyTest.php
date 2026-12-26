<?php

namespace TryHackX\HomepageBlocks\Tests\unit;

use Flarum\Settings\MemoryCacheSettingsRepository;
use Flarum\Settings\SettingsRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class TrackerKeyTest extends TestCase
{
    private const ID = '0123456789abcdef';

    private array $settings;

    protected function setUp(): void
    {
        $this->settings = ['api_url' => 'https://tracker.example.org', 'api_key_id' => self::ID, 'api_secret' => str_repeat('a', 64) . '@tracker.example.org', 'sync_enabled' => '1'];
    }

    private function client(int $status = 200, string $raw = '{"ok":true}'): TrackerWhitelistClient
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn ($key) => $this->settings[str_replace('tryhackx-homepage-blocks.whitelist_', '', $key)] ?? null);
        $store = new class implements Store {
            public array $data = [];
            public function usable(): bool { return true; }
            public function read(string $key): ?array { return isset($this->data[$key]) ? ['value' => $this->data[$key], 'age' => 0] : null; }
            public function write(string $key, array $value, ?int $ttl = null): void { $this->data[$key] = $value; }
            public function withLock(string $key, callable $fn, bool $wait = true, mixed $fallback = null, int $seconds = 10): mixed { return $fn(); }
        };

        return new class($settings, new NullLogger(), $store, $status, $raw) extends TrackerWhitelistClient {
            public array $sent = [];

            public function __construct($settings, $logger, $store, public int $status, public string $raw)
            {
                parent::__construct($settings, $logger, $store);
            }

            protected function transport(string $method, string $url, array $headers, ?string $body, int $timeout): array
            {
                $this->sent[] = [$url, $headers[1], $timeout];

                return ['raw' => $this->raw, 'status' => $this->status, 'error' => '', 'retry_after' => null];
            }
        };
    }

    #[Test]
    public function the_stored_secret_goes_only_to_the_host_it_was_saved_for(): void
    {
        $client = $this->client();
        $this->assertSame('secret_for_other_host', $client->ping(['api_url' => 'https://evil.example.org'])['error']);
        $this->settings['api_url'] = 'https://evil.example.org';
        $this->settings['api_secret_host'] = 'evil.example.org';
        $this->assertSame('secret_for_other_host', $client->ping()['error']);
        $this->assertFalse($client->isConfigured());
        $this->assertSame([], $client->sent);

        $this->settings['api_url'] = 'https://tracker.example.org/panel';
        $this->assertTrue($client->ping()['ok']);
        $this->assertSame('Authorization: Bearer ' . self::ID . '.' . str_repeat('a', 64), $client->sent[0][1]);
        $this->assertTrue($client->ping(['api_url' => 'https://other.example.org', 'api_secret' => str_repeat('b', 64)])['ok'], 'a secret typed now goes where it was typed for');
    }

    #[Test]
    public function a_secret_saved_by_an_older_version_keeps_working(): void
    {
        $this->settings['api_secret'] = str_repeat('a', 64);
        $this->assertTrue($this->client()->ping()['ok']);
    }

    #[Test]
    public function a_test_of_unsaved_values_never_touches_the_running_sync(): void
    {
        $client = $this->client(403, '{"error":"forbidden"}');
        $client->ping(['api_secret' => str_repeat('b', 64)]);
        $this->assertNull($client->cooldown());
        $this->assertNull($client->lastError());

        $client->ping();
        $this->assertSame('auth', $client->cooldown()['reason']);
        $this->assertSame('auth', $client->lastError()['code']);

        $client->status = 200;
        $client->raw = '{"ok":true}';
        $client->ping(['api_secret' => str_repeat('b', 64)]);
        $this->assertNotNull($client->cooldown(), 'a good key that is not saved does not lift the pause of a bad saved one');
        $client->ping(['api_url' => 'https://tracker.example.org/', 'api_key_id' => strtoupper(self::ID)]);
        $this->assertNull($client->cooldown(), 'the same values typed again are the saved ones');
    }

    #[Test]
    public function a_deadline_shortens_every_call_and_stops_the_next_one(): void
    {
        $client = $this->client();
        $client->workUntil(microtime(true) + 3);
        $this->assertTrue($client->ping()['ok']);
        $this->assertSame(3, $client->sent[0][2]);
        $client->workUntil(microtime(true) + 0.2);
        $this->assertSame('paced', $client->ping()['error']);
        $this->assertCount(1, $client->sent);
        $client->workUntil(null);
        $this->assertTrue($client->ping()['ok']);
        $this->assertSame(6, $client->sent[1][2]);
    }

    public static function addresses(): array
    {
        return [
            ['https://tracker.example.org', null], ['http://tracker.example.org', 'insecure_url'], ['http://127.0.0.1:8080', null], ['http://localhost', null],
            ['http://10.0.0.5', null], ['http://[::1]:81', null], ['http://8.8.8.8', 'insecure_url'], ['ftp://x', 'invalid_url'], ['', 'invalid_url'],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function plain_http_is_for_local_addresses_only(string $url, ?string $problem): void
    {
        $this->assertSame($problem, TrackerWhitelistClient::urlProblem($url));
    }

    #[Test]
    public function a_redirect_is_named_and_not_followed(): void
    {
        $this->assertSame('redirect', $this->client(301, '')->ping()['error']);
    }
}
