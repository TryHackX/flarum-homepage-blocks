<?php

namespace TryHackX\HomepageBlocks\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Foundation\Paths;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\HomepageBlocks\Service\TrackerStats;

class TrackerStatsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'tryhackx-homepage-blocks');
        $topic = fn (int $id, array $more = []): array => $more + ['id' => $id, 'title' => "D$id", 'user_id' => 2, 'created_at' => Carbon::now(), 'comment_count' => 1, 'last_post_number' => 1];
        $this->prepareDatabase([
            User::class => [['id' => 2, 'username' => 'poster', 'email' => 'poster@machine.local', 'is_email_confirmed' => 1]],
            Discussion::class => [$topic(1), $topic(2), $topic(3, ['is_private' => true]), $topic(4, ['hidden_at' => Carbon::now()])],
        ]);
    }

    protected function stats(array $query = []): ?array
    {
        $response = $this->send($this->request('GET', '/api/tryhackx/homepage/stats')->withQueryParams($query));
        $this->assertSame(200, $response->getStatusCode());

        return json_decode((string) $response->getBody(), true);
    }

    #[Test]
    public function hidden_and_private_discussions_are_not_counted(): void
    {
        $this->setting('tryhackx-homepage-blocks.stats_enabled', '1');
        array_map('unlink', glob($this->app()->getContainer()->make(Paths::class)->storage.'/cache/tryhackx_store/*/'.sha1('stats:internal').'.json') ?: []);

        $data = $this->stats()['data'];
        $this->assertSame([2, 2], [$data['discussions'], $data['users']]);
        $this->assertNull($data['total_views'], 'the figure of an extension that is off is not a zero');
    }

    #[Test]
    public function nothing_is_told_when_the_statistics_are_off(): void
    {
        $this->assertNull($this->stats()['data']);
        $this->assertNull($this->stats(['source' => 'external'])['external']);
    }

    #[Test]
    public function nothing_is_told_when_the_forum_is_closed_for_the_reader(): void
    {
        $this->setting('tryhackx-homepage-blocks.stats_enabled', '1');
        $this->database()->table('group_permission')->where('permission', 'viewForum')->delete();

        $this->assertNull($this->stats()['data']);
    }

    #[Test]
    public function the_answer_of_the_tracker_is_read(): void
    {
        $xml = '<stats><uptime>90061</uptime><torrents><count_mutex>12</count_mutex></torrents><peers><count>50</count></peers><seeds><count>30</count></seeds><completed><count>700</count></completed></stats>';
        $read = new \ReflectionMethod(TrackerStats::class, 'read');
        $service = $this->app()->getContainer()->make(TrackerStats::class);

        $this->assertSame(['torrents' => 12, 'seeds' => 30, 'leechers' => 20, 'peers' => 50, 'completed' => 700, 'uptime' => 90061], $read->invoke($service, $xml));
        $this->assertNull($read->invoke($service, 'not xml'));
    }
}
