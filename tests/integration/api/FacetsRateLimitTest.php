<?php

namespace TryHackX\HomepageBlocks\Tests\integration\api;

use Flarum\Testing\integration\TestCase;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class FacetsRateLimitTest extends TestCase
{
    protected string $ip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'tryhackx-homepage-blocks');

        foreach (['enabled' => '1', 'start' => '6', 'cost_search' => '3', 'guest_extra' => '0', 'refill_amount' => '1', 'refill_seconds' => '3600', 'block_seconds' => '60'] as $key => $value) {
            $this->setting('tryhackx-homepage-blocks.ratelimit_' . $key, $value);
        }

        $this->ip = '2001:db8:' . implode(':', str_split(bin2hex(random_bytes(4)), 4)) . '::1';
    }

    protected function call(string $method, string $path, array $query = []): ResponseInterface
    {
        return $this->send((new ServerRequest(['REMOTE_ADDR' => $this->ip], [], $path, $method))->withQueryParams($query)->withAttribute('bypassCsrfToken', true));
    }

    protected function search(array $filter, array $more = []): int
    {
        return $this->call('GET', '/api/discussions', ['filter' => $filter] + $more)->getStatusCode();
    }

    protected function facets(array $filter, array $more = []): int
    {
        return $this->call('GET', '/api/tryhackx/homepage/facets', ['filter' => $filter] + $more)->getStatusCode();
    }

    #[Test]
    public function a_pre_flight_pays_for_the_list_its_pages_its_sorts_and_the_counts(): void
    {
        $this->assertSame(200, $this->call('POST', '/api/tryhackx/homepage/points/check', ['action' => 'search', 'filter' => ['title' => 'matrix']])->getStatusCode());
        $this->assertSame(200, $this->search(['title' => 'matrix']));
        $this->assertSame(200, $this->facets(['title' => 'matrix']));
        $this->assertSame(200, $this->search(['title' => 'matrix'], ['page' => ['offset' => 20]]));
        $this->assertSame(200, $this->search(['title' => 'matrix'], ['sort' => 'createdAt']));
        $this->assertSame(200, $this->search(['title' => 'Matrix ', 'dateInterval' => '1y']));

        $this->assertSame(200, $this->search(['title' => 'another']));
        $refused = $this->call('GET', '/api/discussions', ['filter' => ['title' => 'third']]);
        $this->assertSame(429, $refused->getStatusCode());
        $this->assertSame('rate_limited', json_decode((string) $refused->getBody(), true)['error']);
        $this->assertSame(200, $this->search(['title' => 'matrix'], ['page' => ['offset' => 40]]), 'a paid search keeps loading');
    }

    #[Test]
    public function the_old_script_without_the_filter_in_its_pre_flight_pays_once_too(): void
    {
        $this->assertSame(200, $this->call('POST', '/api/tryhackx/homepage/points/check', ['action' => 'search', 'facets' => '1'])->getStatusCode());
        $this->assertSame(200, $this->search(['title' => 'matrix']));
        $this->assertSame(200, $this->facets(['title' => 'matrix']));
        $this->assertSame(200, $this->search(['title' => 'another']));
        $this->assertSame(429, $this->search(['title' => 'third']));
    }

    public static function disguises(): array
    {
        return [[['-title' => 'matrix']], [['-user' => 'bob']], [['title' => '  matrix']], [['-title' => 'x', 'title' => 'matrix']]];
    }

    #[Test]
    #[DataProvider('disguises')]
    public function a_minus_or_spaces_do_not_hide_a_search(array $filter): void
    {
        $codes = [];
        for ($i = 0; $i < 4; $i++) {
            $key = array_key_last($filter);
            $codes[] = $this->search([$key => $filter[$key] . $i] + $filter);
        }
        $this->assertSame([200, 200, 429, 429], $codes);
    }

    #[Test]
    public function light_requests_are_never_charged(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->assertSame(200, $this->facets(['dateInterval' => '1w'], ['category' => 'x' . $i]));
            $this->assertSame(200, $this->search(['title' => 'a']));
        }
    }

    #[Test]
    public function hand_typed_ranges_cost_a_point_and_never_block_the_search(): void
    {
        $codes = [];
        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->facets(['createdRange' => (1000 + $i) . '..']);
        }
        $this->assertSame(6, count(array_filter($codes, fn ($c) => $c === 200)));
        $this->assertSame(200, $this->search(['createdRange' => '1..']), 'the list itself is free');
    }

    #[Test]
    public function an_address_with_a_search_opened_without_points_gives_an_empty_list_not_a_broken_page(): void
    {
        $open = fn (string $title) => (string) $this->call('GET', '/', ['filter' => ['title' => $title]])->getBody();
        $open('matrix');
        $open('another');
        $page = $open('third');
        $this->assertStringContainsString('"rateLimited":', $page);
        $this->assertStringNotContainsString('"error":"rate_limited"', $page);
    }
}
