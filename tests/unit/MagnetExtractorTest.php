<?php

namespace TryHackX\HomepageBlocks\Tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\HomepageBlocks\Service\MagnetExtractor;

class MagnetExtractorTest extends TestCase
{
    private const HASH = 'aeb79b5a45543c7db600a6a09ac02205809f5cbe';

    public static function texts(): array
    {
        $m = 'magnet:?xt=urn:btih:' . self::HASH;

        return [
            [$m . '&dn=[YTS]Movie&tr=udp%3A%2F%2Ft.example.org', $m . '&dn=[YTS]Movie&tr=udp%3A%2F%2Ft.example.org', '[YTS]Movie'],
            ['[b]' . $m . '&dn=Film[/b]', $m . '&dn=Film', 'Film'],
            ['see [' . $m . '&dn=Film] now', $m . '&dn=Film', 'Film'],
            ['[' . $m . '&dn=[A]Film]', $m . '&dn=[A]Film', '[A]Film'],
        ];
    }

    #[Test]
    #[DataProvider('texts')]
    public function square_brackets_in_a_name_do_not_cut_the_link(string $text, string $uri, string $name): void
    {
        $this->assertSame([self::HASH => ['magnet' => $uri, 'name' => $name]], MagnetExtractor::extract($text));
    }
}
