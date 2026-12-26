<?php

namespace TryHackX\HomepageBlocks\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class TitleUserFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'tryhackx-homepage-blocks');

        $now = Carbon::now();
        $d = fn (int $id, string $title, int $user) => [
            'id' => $id, 'title' => $title, 'user_id' => $user, 'created_at' => $now, 'last_posted_at' => $now,
            'comment_count' => 1, 'last_post_number' => 1,
        ];

        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'per_cent', 'email' => 'per_cent@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'perXcent', 'email' => 'perxcent@machine.local', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                $d(1, 'Back\\slash Movie (2020)', 3),
                $d(2, 'Backslash Movie (2020)', 3),
                $d(3, '100% Wolf (2020)', 3),
                $d(4, '1000 Wolf (2020)', 4),
                $d(5, 'snake_case notes', 4),
                $d(6, 'snakeXcase notes', 4),
                $d(7, 'Wow! Such title', 4),
                $d(8, 'Wow Such title', 4),
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $schema = $this->database()->getSchemaBuilder();
        if ($schema->hasColumn('users', 'nickname')) {
            $schema->table('users', fn ($table) => $table->dropColumn('nickname'));
            $this->database()->table('discussions')->delete();
            $this->database()->table('users')->whereIn('id', [3, 4])->delete();
        }
        parent::tearDown();
    }

    protected function ids(array $filter): array
    {
        $response = $this->send($this->request('GET', '/api/discussions')->withQueryParams(['filter' => $filter]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $ids = array_map(fn ($r) => (int) $r['id'], json_decode((string) $response->getBody(), true)['data']);
        sort($ids);

        return $ids;
    }

    #[Test]
    public function wildcards_and_the_escape_character_are_literal_in_a_title_search(): void
    {
        $this->assertSame([3], $this->ids(['title' => '100%']), '% is not a wildcard');
        $this->assertSame([5], $this->ids(['title' => 'e_c']), '_ is not a wildcard');
        $this->assertSame([1], $this->ids(['title' => 'k\\s']), 'a backslash is just a character');
        $this->assertSame([7], $this->ids(['title' => 'Wow!']), 'nor is the escape character itself');
        $this->assertSame([1, 2], $this->ids(['title' => 'movie']), 'case-insensitive substring as before');
    }

    #[Test]
    public function wildcards_are_literal_in_a_user_search(): void
    {
        $this->assertSame([1, 2, 3], $this->ids(['user' => 'r_c']));
        $this->assertSame([4, 5, 6, 7, 8], $this->ids(['user' => 'rXc']));
    }

    #[Test]
    public function one_character_never_filters_and_two_do(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], $this->ids(['title' => '1']));
        $this->assertSame([], $this->ids(['title' => '1%']), 'two characters are searched, % literally');
        $this->assertSame([3, 4, 7, 8], $this->ids(['title' => 'wo']));
    }

    #[Test]
    public function a_nickname_shown_on_the_list_finds_its_topics(): void
    {
        $this->app();
        $schema = $this->database()->getSchemaBuilder();
        if (! $schema->hasColumn('users', 'nickname')) {
            $schema->table('users', fn ($table) => $table->string('nickname', 150)->nullable());
        }
        $this->database()->table('users')->where('id', 3)->update(['nickname' => 'Kasia']);
        $extensions = new class($this->app()->getContainer()->make(\Flarum\Extension\ExtensionManager::class)) extends \Flarum\Extension\ExtensionManager {
            public function __construct(private \Flarum\Extension\ExtensionManager $real)
            {
            }

            public function isEnabled($extension): bool
            {
                return $extension === 'flarum-nicknames' || $this->real->isEnabled($extension);
            }
        };
        $this->app()->getContainer()->when(\TryHackX\HomepageBlocks\Search\UserFilter::class)->needs(\Flarum\Extension\ExtensionManager::class)->give(fn () => $extensions);
        $query = function (string $value, bool $negate) use ($extensions) {
            $state = new \Flarum\Search\Database\DatabaseSearchState(new \Flarum\User\Guest(), false);
            $state->setQuery(Discussion::query());
            (new \TryHackX\HomepageBlocks\Search\UserFilter($extensions))->filter($state, $value, $negate);

            return $state->getQuery()->orderBy('id')->pluck('id')->all();
        };

        $this->assertSame([1, 2, 3], $query('kasia', false));
        $this->assertSame([1, 2, 3], $query('per_cent', false));
        $this->assertSame([4, 5, 6, 7, 8], $query('kasia', true), 'people without a nickname stay');
    }

    #[Test]
    public function today_can_start_at_the_visitors_midnight(): void
    {
        $quarter = intdiv(time(), 900) * 900;
        $this->database()->table('discussions')->where('id', '<=', 4)->update(['created_at' => Carbon::createFromTimestamp($quarter - 7200)]);
        $since = fn (int $ago) => $this->ids(['dateInterval' => 'since:' . ($quarter - $ago)]);

        $this->assertSame([5, 6, 7, 8], $since(3600));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], $since(10800));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], $this->ids(['dateInterval' => 'since:' . ($quarter - 200 * 3600)]), 'older than two days is ignored');
        $this->assertTrue(\TryHackX\HomepageBlocks\Search\FacetCounter::isCacheable(['dateInterval' => 'since:' . ($quarter - 3600)]));
        $this->assertFalse(\TryHackX\HomepageBlocks\Search\FacetCounter::isCacheable(['dateInterval' => 'since:' . ($quarter - 3601)]));
    }
}
