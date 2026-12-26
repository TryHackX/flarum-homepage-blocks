<?php

namespace TryHackX\HomepageBlocks\Tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\HomepageBlocks\Meta\ExtractorConfig;
use TryHackX\HomepageBlocks\Meta\MediaWords;

class MediaWordsTest extends TestCase
{
    public static function titles(): array
    {
        return [
            ['Outer Banks (2020) [2160p] [WEB-DL] [PL]', '2160p', 'web', ',pl,'],
            ['Matrix 1999 1080p BluRay x264 Lektor PL ENG', '1080p', 'bluray', ',pl,en,'],
            ['Film (2024) REMUX 4K UHD MULTi', '2160p', 'remux', ',multi,'],
            ['Nowość (2026) HDCAM 720p', '720p', 'cam', null],
            ['Stary film [DVDRip] [Napisy]', null, 'dvd', ',pl,'],
            ['Polish Wedding (1998)', null, null, null],
            ['It (2017)', null, null, null],
            ['The Web of Fear (1968) HDTV', null, 'hdtv', null],
            ['Zwykły temat bez niczego', null, null, null],
        ];
    }

    #[Test]
    #[DataProvider('titles')]
    public function quality_source_and_language_come_from_the_title(string $title, ?string $quality, ?string $source, ?string $language): void
    {
        $this->assertSame(compact('quality', 'source', 'language'), MediaWords::read($title, ExtractorConfig::defaults()->languages));
    }

    #[Test]
    public function the_list_of_languages_is_read_line_by_line(): void
    {
        $this->assertSame(['pl' => ['PL', 'Polski'], 'cz' => ['CZ']], MediaWords::languages("PL: PL, Polski\n\nbad line\nx: Y\ncz: CZ"));
    }
}
