<?php

namespace TryHackX\HomepageBlocks\Http;

use Carbon\Carbon;
use Flarum\Api\Client;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Http\Exception\RouteNotFoundException;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Guest;
use Laminas\Diactoros\Response\TextResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Search\FacetCounter;
use TryHackX\HomepageBlocks\Security\RateLimiter;
use TryHackX\HomepageBlocks\Service\SavedViews;

class FeedController implements RequestHandlerInterface
{
    public const SETTING = 'tryhackx-homepage-blocks.feed_enabled';

    protected const ITEMS = 30;
    protected const FRESH = 600;

    public function __construct(
        protected Client $api,
        protected DiscussionResource $discussions,
        protected SettingsRepositoryInterface $settings,
        protected Store $store,
        protected RateLimiter $limiter,
        protected UrlGenerator $url
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (! $this->settings->get(self::SETTING)) {
            throw new RouteNotFoundException();
        }

        $query = SavedViews::query(http_build_query($request->getQueryParams()));
        $key = 'feed:'.sha1($query);
        $read = $this->store->read($key);

        if ($read !== null && $read['age'] <= self::FRESH) {
            return $this->answer($read['value']['xml']);
        }

        parse_str($query, $params);
        $filter = $params['filter'] ?? [];
        $allowed = FacetCounter::isHeavy($filter) ? $this->limiter->verifySearch($request, $filter) : $this->limiter->verifyCount($request);

        if (! $allowed['ok']) {
            return new TextResponse('', 429, ['Retry-After' => (string) max(1, (int) ($allowed['retry_after'] ?? 60))]);
        }

        $xml = $this->draw($this->topics($request, $filter, $params['sort'] ?? null), $query);
        $this->store->write($key, ['xml' => $xml], self::FRESH);

        return $this->answer($xml);
    }

    protected function answer(string $xml): ResponseInterface
    {
        return new TextResponse($xml, 200, ['Content-Type' => 'application/rss+xml; charset=utf-8', 'Cache-Control' => 'public, max-age='.self::FRESH]);
    }

    protected function topics(ServerRequestInterface $request, array $filter, ?string $sort): array
    {
        $response = $this->api->withoutErrorHandling()->withParentRequest($request)->withActor(new Guest())->withQueryParams([
            'filter' => $filter,
            'sort' => $this->discussions->sortMap()[$sort] ?? '-createdAt',
            'include' => 'tags',
            'page' => ['limit' => self::ITEMS],
        ])->get('/discussions');

        return json_decode((string) $response->getBody(), true) ?? [];
    }

    protected function draw(array $document, string $query): string
    {
        $forum = $this->url->to('forum');
        $tags = array_column(array_filter($document['included'] ?? [], fn (array $one): bool => $one['type'] === 'tags'), 'attributes', 'id');
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->startElement('channel');
        $xml->writeElement('title', (string) $this->settings->get('forum_title'));
        $xml->writeElement('link', $forum->base().($query === '' ? '' : "?$query"));
        $xml->writeElement('description', (string) $this->settings->get('forum_description'));

        foreach ($document['data'] ?? [] as $topic) {
            $link = $forum->route('discussion', ['id' => $topic['attributes']['slug']]);
            $xml->startElement('item');
            $xml->writeElement('title', $topic['attributes']['title']);
            $xml->writeElement('link', $link);
            $xml->writeElement('guid', $link);
            $xml->writeElement('pubDate', Carbon::parse($topic['attributes']['createdAt'])->toRssString());

            foreach ($topic['relationships']['tags']['data'] ?? [] as $tag) {
                $xml->writeElement('category', $tags[$tag['id']]['name'] ?? '');
            }

            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();

        return $xml->outputMemory();
    }
}
