<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Servers;

use Flute\Core\Servers\MapPictures;
use PHPUnit\Framework\TestCase;

final class MapPicturesTest extends TestCase
{
    private const ITEMS = [
        ['title' => 'de_cache(2022.ver)', 'url' => 'https://a/1', 'map' => true],
        ['title' => 'de_cache_warmup', 'url' => 'https://a/2', 'map' => true],
        ['title' => 'De_Cache', 'url' => 'https://a/3', 'map' => true],
    ];

    public function testExactTitleWinsOverALooseOne(): void
    {
        self::assertSame('https://a/3', MapPictures::pick(self::ITEMS, 'de_cache'));
    }

    public function testNameAsAWholeWordOfAMapIsTheFallback(): void
    {
        self::assertSame('https://a/1', MapPictures::pick(array_slice(self::ITEMS, 0, 2), 'de_cache'));
    }

    public function testALongerMapIsNotTakenForAShorterOne(): void
    {
        self::assertNull(MapPictures::pick([self::ITEMS[1]], 'de_cache'));
    }

    public function testAnItemThatIsNotAMapNeedsTheExactTitle(): void
    {
        $sticker = ['title' => 'de_cache Stop Sign', 'url' => 'https://a/4', 'map' => false];

        self::assertNull(MapPictures::pick([$sticker], 'de_cache'));
    }

    public function testAnItemAskedForByIdNeedsNoTitle(): void
    {
        self::assertSame('https://a/2', MapPictures::pick([[
            'title' => '',
            'url' => 'https://a/2',
            'map' => false,
        ]], null));
    }

    public function testAMapNameThatCouldLeaveTheFolderIsRefused(): void
    {
        self::assertNull(MapPictures::url('730', '../../x'));
        self::assertNull(MapPictures::url('../730', 'de_cache'));
    }
}
