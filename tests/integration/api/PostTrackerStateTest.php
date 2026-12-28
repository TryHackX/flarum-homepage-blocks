<?php

namespace TryHackX\HomepageBlocks\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class PostTrackerStateTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected const STATES = [1 => 'ok', 2 => 'banned', 3 => 'removed', 4 => 'pending', 5 => 'ok', 6 => 'ok'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('tryhackx-homepage-blocks');
        $this->setting('tryhackx-homepage-blocks.whitelist_sync_enabled', '1');
        $each = fn (callable $row): array => array_map($row, array_keys(self::STATES));
        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1]],
            Discussion::class => $each(fn (int $id): array => ['id' => $id, 'title' => "Topic $id", 'slug' => "t$id", 'user_id' => 2, 'first_post_id' => $id, 'created_at' => Carbon::now(), 'comment_count' => 1, 'last_post_number' => 1]),
            Post::class => $each(fn (int $id): array => ['id' => $id, 'discussion_id' => $id, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'created_at' => Carbon::now(), 'content' => '<t><p>Text</p></t>']),
            'homepage_magnets' => $each(fn (int $id): array => ['hash' => $this->hash($id), 'post_id' => $id, 'discussion_id' => $id]),
            'homepage_tracker_hashes' => $each(fn (int $id): array => ['hash' => $this->hash($id), 'discussion_id' => $id, 'post_id' => $id, 'state' => self::STATES[$id], 'note' => $id === 2 ? 'A copy' : null, 'at' => Carbon::now()]),
        ]);
    }

    protected function hash(int $id): string
    {
        return str_repeat((string) $id, 40);
    }

    /**
     * @return array{array<int, array<int, array{hash: string, state: string, note: ?string}>|null>, int} post id => what its reader sees, and how many queries it took
     */
    protected function posts(?int $asUser): array
    {
        $this->app();
        $asked = 0;
        $this->database()->listen(function ($query) use (&$asked): void {
            $asked += (int) str_contains($query->sql, 'homepage_tracker_hashes');
        });
        $response = $this->send($this->request('GET', '/api/posts', $asUser ? ['authenticatedAs' => $asUser] : [])->withQueryParams(['filter' => ['author' => 'normal']]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $seen = [];

        foreach (json_decode((string) $response->getBody(), true)['data'] as $post) {
            $seen[(int) $post['id']] = $post['attributes']['homepageTracker'] ?? null;
        }

        ksort($seen);

        return [$seen, $asked];
    }

    #[Test]
    public function a_list_of_posts_asks_once_for_all_their_torrents(): void
    {
        $state = fn (int $id): array => self::STATES[$id] === 'removed' ? [] : [['hash' => $this->hash($id), 'state' => self::STATES[$id], 'note' => $id === 2 ? 'A copy' : null]];
        $expected = array_combine(array_keys(self::STATES), array_map($state, array_keys(self::STATES)));

        $this->assertSame([$expected, 1], $this->posts(2));
        $this->assertSame([$expected, 1], $this->posts(1));
    }

    #[Test]
    public function other_people_are_told_nothing_and_nothing_is_asked(): void
    {
        $nothing = array_fill_keys(array_keys(self::STATES), null);

        $this->assertSame([$nothing, 0], $this->posts(3));
        $this->assertSame([$nothing, 0], $this->posts(null));
    }

    #[Test]
    public function a_post_read_again_shows_the_present_state_once(): void
    {
        $this->assertSame('ok', $this->posts(2)[0][1][0]['state']);
        $this->database()->table('homepage_tracker_hashes')->where('hash', $this->hash(1))->update(['state' => 'banned']);

        $this->assertSame([['hash' => $this->hash(1), 'state' => 'banned', 'note' => null]], $this->posts(2)[0][1]);
    }
}
