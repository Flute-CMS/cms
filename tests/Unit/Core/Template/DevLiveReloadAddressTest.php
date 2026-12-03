<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use PHPUnit\Framework\TestCase;

/**
 * The hot-reload body morph refetches the page it was asked for. If an htmx swap moved the visitor on
 * meanwhile (a tab of the page, a pushed address), that answer is the old page and must not be drawn.
 */
final class DevLiveReloadAddressTest extends TestCase
{
    public function test_a_morph_answer_for_an_address_left_meanwhile_is_dropped(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/app/Core/Template/Concerns/DevLiveReload.php');

        self::assertMatchesRegularExpression(
            '/function morph\(\)\{var asked=location\.href;[^\n]*fetch\(asked,/',
            $source,
        );
        self::assertStringContainsString(
            'if(location.href!==asked){morph();return;}try{if(!replaceBody(html))',
            $source,
        );
    }
}
