<?php

namespace TryHackX\HomepageBlocks\Security {
    function time(): int
    {
        return \TryHackX\HomepageBlocks\Tests\unit\PointsManagerTest::$now;
    }
}

namespace TryHackX\HomepageBlocks\Tests\unit {

    use Flarum\Settings\SettingsRepositoryInterface;
    use Laminas\Diactoros\ServerRequest;
    use PHPUnit\Framework\Attributes\Test;
    use PHPUnit\Framework\TestCase;
    use TryHackX\HomepageBlocks\Cache\Store;
    use TryHackX\HomepageBlocks\Security\PointsManager;

    class PointsManagerTest extends TestCase
    {
        public static int $now = 1_000_000;

        private const IP = '203.0.113.5';

        private function points(array $settings = []): PointsManager
        {
            $repository = new class($settings) implements SettingsRepositoryInterface {
                public function __construct(private array $values)
                {
                }

                public function all(): array
                {
                    return $this->values;
                }

                public function get(string $key, mixed $default = null): mixed
                {
                    return $this->values[str_replace('tryhackx-homepage-blocks.ratelimit_', '', $key)] ?? $default;
                }

                public function set(string $key, mixed $value): void
                {
                }

                public function delete(string $keyLike): void
                {
                }
            };
            $store = new class implements Store {
        public function usable(): bool { return true; }
                public array $data = [];

                public function read(string $key): ?array
                {
                    return isset($this->data[$key]) ? ['value' => $this->data[$key], 'age' => 0] : null;
                }

                public function write(string $key, array $value, ?int $ttl = null): void
                {
                    $this->data[$key] = json_decode(json_encode($value), true);
                }

                public function withLock(string $key, callable $fn, bool $wait = true, mixed $fallback = null, int $seconds = 10): mixed
                {
                    return $fn();
                }
            };

            return new PointsManager($repository, $store);
        }

        private function guest(PointsManager $points, string $search): array
        {
            return $points->spend(self::IP, $points->getCost(true), $search);
        }

        #[Test]
        public function a_guest_typing_one_title_with_pauses_is_never_refused(): void
        {
            $points = $this->points();
            foreach (['ma', 'mat', 'matri', 'matrix', 'matrix 1', 'matrix 19', 'matrix 1999'] as $typed) {
                $this->assertTrue($this->guest($points, $typed)['ok'], $typed);
                self::$now += 1;
            }
        }

        #[Test]
        public function waiting_as_long_as_the_answer_says_is_enough(): void
        {
            foreach (['full', 'empty'] as $reset) {
                $points = $this->points(['block_reset' => $reset]);
                $refusals = 0;
                for ($i = 0; $i < 200; $i++) {
                    $r = $this->guest($points, "$reset word $i");
                    if (! $r['ok']) {
                        $refusals++;
                        self::$now += $r['retry_after'];
                        $this->assertTrue($this->guest($points, "$reset word $i")['ok'], "$reset, refusal $refusals, waited {$r['retry_after']}");
                    }
                }
                $this->assertGreaterThan(50, $refusals);
            }
        }

        #[Test]
        public function a_flood_of_different_words_ends_with_a_block(): void
        {
            foreach (['full' => 60, 'empty' => 60] as $reset => $seconds) {
                $points = $this->points(['block_reset' => $reset]);
                $refused = [];
                for ($i = 0; $i < 30; $i++) {
                    $r = $this->guest($points, "$reset flood $i");
                    if (! $r['ok']) {
                        $refused[] = $r['retry_after'];
                    }
                    self::$now += 1;
                }
                $this->assertGreaterThan(40, max($refused), json_encode($refused));
                self::$now += end($refused);
                $this->assertTrue($this->guest($points, "$reset later")['ok'], "$reset: the last answer said " . end($refused));
            }
        }

        #[Test]
        public function one_search_is_paid_once_with_its_pages_counts_and_sorts(): void
        {
            $points = $this->points();
            $first = $this->guest($points, 'matrix');
            for ($i = 0; $i < PointsManager::PAID_USES; $i++) {
                $this->assertSame($first['balance'], $this->guest($points, 'matrix')['balance']);
            }
            $this->assertLessThan($first['balance'], $this->guest($points, 'matrix')['balance'], 'and pays again after that many uses');
        }

        #[Test]
        public function the_refill_period_already_waited_survives_a_payment(): void
        {
            $points = $this->points(['start' => '12', 'refill_seconds' => '100', 'refill_amount' => '2', 'guest_extra' => '0']);
            $this->assertSame(9.0, $points->spend(self::IP, 3.0, 'a')['balance']);
            self::$now += 50;
            $this->assertSame(6.0, $points->spend(self::IP, 3.0, 'b')['balance']);
            self::$now += 50;
            $this->assertSame(5.0, $points->spend(self::IP, 3.0, 'c')['balance']);
        }

        #[Test]
        public function counting_never_blocks_the_search(): void
        {
            $points = $this->points(['start' => '5', 'guest_extra' => '0']);
            for ($i = 0; $i < 40; $i++) {
                $points->spend(self::IP, 1.0, null, false);
            }
            $this->assertLessThanOrEqual(9, $this->guest($points, 'x')['retry_after'] ?? 0);
        }

        #[Test]
        public function an_ipv6_network_and_a_mapped_ipv4_share_one_budget(): void
        {
            $ip = fn (string $ip) => $this->points()->getIp((new ServerRequest())->withAttribute('ipAddress', $ip));
            $this->assertSame($ip('2001:db8:1:2::5'), $ip('2001:db8:1:2:ffff::9'));
            $this->assertNotSame($ip('2001:db8:1:2::5'), $ip('2001:db8:1:3::5'));
            $this->assertSame('83.12.44.7', $ip('::ffff:83.12.44.7'));
            $this->assertSame('83.12.44.7', $ip('83.12.44.7'));
        }
    }
}
