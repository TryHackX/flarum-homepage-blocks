<?php

namespace TryHackX\HomepageBlocks\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Settings\Event\Reset;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class IdeasTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    protected const S = 'tryhackx-homepage-blocks.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'tryhackx-homepage-blocks');
        $topic = fn (int $id, string $title, array $more = []): array => $more + ['id' => $id, 'title' => $title, 'slug' => "t$id", 'user_id' => 2, 'first_post_id' => $id, 'created_at' => Carbon::now()->subDays($id), 'comment_count' => 1, 'last_post_number' => 1];
        $post = fn (int $id, string $text): array => ['id' => $id, 'discussion_id' => $id, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'created_at' => Carbon::now(), 'content' => "<t><p>$text</p></t>"];
        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1]],
            Tag::class => [
                ['id' => 1, 'name' => 'Films', 'slug' => 'films', 'position' => 0, 'is_primary' => true],
                ['id' => 10, 'name' => 'PL', 'slug' => 'pl', 'position' => null],
                ['id' => 11, 'name' => '1080p', 'slug' => '1080p', 'position' => null],
            ],
            Discussion::class => [$topic(1, 'One (2020) [1080p] [WEB-DL] [PL]'), $topic(2, 'Two (2021) [2160p] [BluRay] [ENG]'), $topic(3, 'Three', ['hidden_at' => Carbon::now()])],
            Post::class => [$post(1, 'magnet:?xt=urn:btih:'.self::HASH), $post(2, 'Text'), $post(3, 'magnet:?xt=urn:btih:'.self::HASH)],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1], ['discussion_id' => 1, 'tag_id' => 10], ['discussion_id' => 1, 'tag_id' => 11], ['discussion_id' => 2, 'tag_id' => 1], ['discussion_id' => 2, 'tag_id' => 11]],
        ]);
    }

    protected function call(string $method, string $path, array $options = [], array $query = []): array
    {
        $response = $this->send($this->request($method, $path, $options)->withQueryParams($query));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true) ?? (string) $response->getBody()];
    }

    protected function set(string $name, string $value): void
    {
        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set(self::S.$name, $value);
    }

    protected function index(): void
    {
        foreach (['enabled', 'f_quality', 'f_source', 'f_language'] as $name) {
            $this->set("adv_$name", '1');
        }

        $this->app()->getContainer()->make(MetaIndexer::class)->indexBatch(0);
    }

    #[Test]
    public function every_group_of_tags_is_counted_without_its_own_choice(): void
    {
        $this->setting(self::S.'tag_groups', '[{"name":"Language","tags":[10]},{"name":"Quality","tags":[11]},{"name":"","tags":[1]}]');

        [, $facets] = $this->call('GET', '/api/tryhackx/homepage/facets', [], ['g1' => 'pl']);
        $this->assertSame([2, 1], [$facets['g1']['total'], $facets['g1']['counts'][10]]);
        $this->assertSame([1, 1], [$facets['g2']['total'], $facets['g2']['counts'][11]]);
        $this->assertArrayNotHasKey('g3', $facets);
        [, $forum] = $this->call('GET', '/api');
        $this->assertSame(['Language', 'Quality'], array_column($forum['data']['attributes']['tryhackxHomepageTagGroups'], 'name'));
    }

    #[Test]
    public function quality_source_and_language_filter_the_list_and_are_counted(): void
    {
        $this->index();
        $ids = fn (array $filter): array => array_column($this->call('GET', '/api/discussions', [], ['filter' => $filter])[1]['data'], 'id');

        $this->assertSame(['2'], $ids(['quality' => '2160p']));
        $this->assertSame(['1'], $ids(['mediaSource' => 'web']));
        $this->assertSame(['1'], $ids(['mediaLanguage' => 'pl']));
        [, $facets] = $this->call('GET', '/api/tryhackx/homepage/facets', [], ['filter' => ['quality' => '1080p']]);
        $this->assertEquals([['1080p' => 1, '2160p' => 1], ['web' => 1], ['pl' => 1]], array_map(fn (string $key): array => $facets[$key]['counts'], ['quality', 'mediaSource', 'mediaLanguage']));
    }

    #[Test]
    public function saved_views_keep_only_what_the_list_understands(): void
    {
        $views = [['name' => ' Mine ', 'query' => 'filter[title]=matrix&filter[evil]=x&filter[tag][]=films&sort=newest&other=1'], ['name' => ''], 'junk'];
        [$status] = $this->call('PATCH', '/api/users/2', ['authenticatedAs' => 2, 'json' => ['data' => ['type' => 'users', 'id' => '2', 'attributes' => ['preferences' => ['tryhackxHomepageViews' => $views]]]]]);
        $this->assertSame(200, $status);

        parse_str(User::query()->find(2)->getPreference('tryhackxHomepageViews')[0]['query'], $query);
        $this->assertSame(['filter' => ['title' => 'matrix', 'tag' => ['films']], 'sort' => 'newest'], $query);
        $this->assertCount(1, User::query()->find(2)->getPreference('tryhackxHomepageViews'));
    }

    #[Test]
    public function the_feed_is_off_until_turned_on_and_shows_public_topics_only(): void
    {
        $this->assertSame(404, $this->send($this->request('GET', '/discussions.rss'))->getStatusCode());

        $this->set('feed_enabled', '1');
        $response = $this->send($this->request('GET', '/discussions.rss')->withQueryParams(['filter' => ['tag' => ['films']], 'sort' => 'oldest']));
        $this->assertSame([200, 'application/rss+xml; charset=utf-8'], [$response->getStatusCode(), $response->getHeaderLine('Content-Type')]);
        $feed = simplexml_load_string((string) $response->getBody());
        $this->assertSame(['Two (2021) [2160p] [BluRay] [ENG]', 'One (2020) [1080p] [WEB-DL] [PL]'], array_map('strval', $feed->xpath('//item/title')));
        $this->assertStringNotContainsString('magnet:', (string) $response->getBody());
    }

    #[Test]
    public function an_author_learns_that_the_torrent_is_already_here(): void
    {
        $this->index();
        $ask = fn (array $body, ?int $asUser = 3): array => $this->call('POST', '/api/tryhackx/homepage/duplicates', ['authenticatedAs' => $asUser, 'json' => $body]);

        $this->assertSame(['One (2020) [1080p] [WEB-DL] [PL]'], array_column($ask(['hashes' => [strtoupper(self::HASH), 'junk']])[1]['data'], 'title'), 'the hidden topic is not told');
        $this->assertSame([], $ask(['hashes' => [self::HASH], 'except' => 1])[1]['data']);

        $this->call('POST', '/api/discussions', ['authenticatedAs' => 1, 'json' => ['data' => ['type' => 'discussions', 'attributes' => ['title' => 'Again', 'content' => 'magnet:?xt=urn:btih:'.self::HASH]]]]);
        $this->assertCount(2, $ask(['hashes' => [self::HASH]])[1]['data']);
        $this->assertSame(['Again'], array_column($this->call('GET', '/api/discussions/1', ['authenticatedAs' => 1])[1]['data']['attributes']['homepageDuplicates'], 'title'));
        $this->assertArrayNotHasKey('homepageDuplicates', $this->call('GET', '/api/discussions/1', ['authenticatedAs' => 3])[1]['data']['attributes']);
    }

    #[Test]
    public function a_corrected_value_is_stronger_than_the_read_one_and_survives_a_rebuild(): void
    {
        $this->index();
        $correct = fn (array $values, int $asUser): array => $this->call('POST', '/api/tryhackx/homepage/topics/1/data', ['authenticatedAs' => $asUser, 'json' => ['values' => $values]]);

        $this->assertSame(403, $correct(['quality' => '720p'], 2)[0], 'off until turned on');
        $this->set('corrections_enabled', '1');
        $this->assertSame(403, $correct(['quality' => '720p'], 3)[0]);
        $this->assertSame(422, $correct(['quality' => 'best'], 2)[0]);

        [$status, $body] = $correct(['quality' => '720p', 'kind' => 'series', 'seasons' => '2', 'language' => 'pl, en'], 2);
        $this->assertSame(200, $status);
        $this->assertSame(['720p', 1, 2, 'pl,en'], array_map(fn (string $name): mixed => $body['data']['values'][$name], ['quality', 'is_series', 'seasons', 'language']));

        $this->app()->getContainer()->make(MetaIndexer::class)->indexBatch(0);
        $data = $this->call('GET', '/api/discussions/1', ['authenticatedAs' => 2])[1]['data']['attributes']['homepageData'];
        $this->assertSame('720p', $data['values']['quality']);
        $this->assertEqualsCanonicalizing(['quality', 'is_series', 'seasons', 'language'], $data['manual']);
        $this->assertArrayNotHasKey('homepageData', $this->call('GET', '/api/discussions/1')[1]['data']['attributes']);

        $correct([], 2);
        $this->assertSame('1080p', $this->database()->table('homepage_discussion_meta')->where('discussion_id', 1)->value('quality'));
    }

    #[Test]
    public function the_order_asked_for_in_the_address_is_used_for_the_first_list(): void
    {
        $this->index();
        $this->set('adv_sort_year', '1');

        $body = (string) $this->send($this->request('GET', '/')->withQueryParams(['sort' => 'hb_year_asc']))->getBody();
        $this->assertLessThan(strpos($body, 'Two (2021)'), strpos($body, 'One (2020)'));
        $body = (string) $this->send($this->request('GET', '/')->withQueryParams(['sort' => 'hb_year_desc']))->getBody();
        $this->assertGreaterThan(strpos($body, 'Two (2021)'), strpos($body, 'One (2020)'));
    }

    #[Test]
    public function a_reset_forgets_every_setting_and_the_secret_is_never_shown(): void
    {
        foreach (['tag_groups' => '[]', 'whitelist_api_secret' => str_repeat('b', 64).'@example.org', 'whitelist_api_key_id' => 'abc', 'meta_size_labels' => 'Size'] as $name => $value) {
            $this->setting(self::S.$name, $value);
        }

        $admin = (string) $this->send($this->request('GET', '/admin', ['authenticatedAs' => 1]))->getBody();
        $this->assertStringNotContainsString(str_repeat('b', 64), $admin);
        $this->assertStringContainsString('"tryhackx-homepage-blocks.whitelist_api_secret_set":"1"', $admin);

        $this->app()->getContainer()->make('events')->dispatch(new Reset(User::query()->find(1), 'tryhackx-homepage-blocks', []));
        $this->assertSame(0, $this->database()->table('settings')->where('key', 'like', 'tryhackx-homepage-blocks.%')->count());
        $this->assertSame('', $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->get(self::S.'tag_groups'));
    }
}
