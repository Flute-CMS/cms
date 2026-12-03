<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\NicknameStyleService;
use Flute\Tests\Support\FluteTestCase;

final class NicknameFontFacesTest extends FluteTestCase
{
    public function test_a_style_font_comes_inline_with_urls_from_its_own_address_not_as_an_import(): void
    {
        $faces = ( new \ReflectionMethod(NicknameStyleService::class, 'fontFaces') )->invoke(
            null,
            '/assets/fonts/unbounded/unbounded.css',
        );

        self::assertStringNotContainsString('@import', $faces);
        self::assertStringContainsString('@font-face', $faces);
        self::assertStringContainsString("url('../assets/fonts/unbounded/Unbounded-latin.woff2')", $faces);
        self::assertStringNotContainsString('/*', $faces);
    }
}
