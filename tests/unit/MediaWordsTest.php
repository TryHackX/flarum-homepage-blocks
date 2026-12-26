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
        $read = MediaWords::read($title, ExtractorConfig::defaults()->languages);
        unset($read['video']);

        $this->assertSame(compact('quality', 'source', 'language'), $read);
    }

    #[Test]
    public function the_codec_comes_from_the_title(): void
    {
        $titles = [
            'Outer Banks (2020 - 2026) [88.23 GiB] [AVC 3 087 kb/s - 20.0 Mb/s] [E-AC-3 640 kb/s]' => 'h264',
            '1917 (2019) [2160p 10 bits HDR] [HEVC 21.4 Mbs]' => 'h265',
            'Film (2024) [1080p x265]' => 'h265',
            'Film (2024) 1080p H.264' => 'h264',
            'Film (2024) [2160p] [AV1]' => 'av1',
            'Stary film [DVDRip] [XviD]' => 'mpeg4',
            'Koncert (1999) [MPEG-2 6 000 kb/s]' => 'mpeg2',
            'Zwykły temat bez niczego' => null,
        ];

        $this->assertSame($titles, array_combine(array_keys($titles), array_map(fn (string $title): ?string => MediaWords::read($title, [])['video'], array_keys($titles))));
    }

    #[Test]
    public function the_list_of_languages_is_read_line_by_line(): void
    {
        $this->assertSame(['pl' => ['PL', 'Polski'], 'cz' => ['CZ']], MediaWords::languages("PL: PL, Polski\n\nbad line\nx: Y\ncz: CZ"));
    }
}
