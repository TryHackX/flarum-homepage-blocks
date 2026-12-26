<?php

namespace TryHackX\HomepageBlocks\Tests\unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\TrackerSync;

class TrackerSyncScheduleTest extends TestCase
{
    public static function servers(): array
    {
        $after = ['answer sent', ['budget' => TrackerSync::BUDGET_SEC, 'sweep' => false, 'rows' => PHP_INT_MAX]];

        return [
            'PHP-FPM or LiteSpeed, a post' => [true, false, true, $after],
            'PHP-FPM or LiteSpeed, the panel' => [true, false, false, ['answer sent', ['budget' => TrackerSync::BUDGET_SEC, 'sweep' => true, 'rows' => PHP_INT_MAX]]],
            'another server with the scheduler' => [false, true, true, []],
            'another server without the scheduler' => [false, false, true, [['budget' => TrackerSync::INLINE_BUDGET_SEC, 'sweep' => false, 'rows' => 1]]],
            'another server, the panel' => [false, false, false, []],
        ];
    }

    #[Test]
    #[DataProvider('servers')]
    public function posting_waits_for_the_tracker_only_where_nothing_else_can_send(bool $finishes, bool $scheduler, bool $inline, array $expected): void
    {
        $sync = new class extends TrackerSync {
            public static bool $finishes = false;
            public static array $log = [];
            public array $atEnd = [];

            public function __construct()
            {
            }

            protected static function finisher(): ?callable
            {
                return self::$finishes ? function (): void { self::$log[] = 'answer sent'; } : null;
            }

            protected function sapi(): string
            {
                return 'apache2handler';
            }

            protected function atEnd(callable $fn): void
            {
                $this->atEnd[] = $fn;
            }

            public function drain(float $budget = self::BUDGET_SEC, bool $sweep = false, int $rows = PHP_INT_MAX): array
            {
                self::$log[] = ['budget' => $budget, 'sweep' => $sweep, 'rows' => $rows];

                return [];
            }
        };
        $sync::$finishes = $finishes;
        $sync::$log = [];
        $cache = new Repository(new ArrayStore());
        if ($scheduler) $cache->forever('flarum:schedule:last_run', Carbon::now()->subMinute());
        $client = (new \ReflectionClass(TrackerWhitelistClient::class))->newInstanceWithoutConstructor();
        (function () use ($cache, $client) {
            $this->cache = $cache;
            $this->client = $client;
            self::$deferred = false;
        })->bindTo($sync, TrackerSync::class)();

        $sync->schedule($inline);
        $sync->schedule($inline);

        $this->assertSame([], $sync::$log, 'nothing is sent while the page is being made');
        $this->assertCount($expected ? 1 : 0, $sync->atEnd);
        foreach ($sync->atEnd as $fn) $fn();
        $this->assertSame($expected, $sync::$log);
        (function () { self::$deferred = false; })->bindTo($sync, TrackerSync::class)();
    }
}
