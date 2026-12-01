<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Store;

use Flute\Core\Store\StoreDirective;
use Flute\Tests\Support\FluteTestCase;

final class StoreDirectiveTest extends FluteTestCase
{
    public function test_hydrate_emits_named_json_island(): void
    {
        $html = ( new StoreDirective() )->hydrate('counter', ['count' => 5, 'step' => 2]);

        self::assertSame(
            '<script type="application/json" data-flute-store="counter">{"count":5,"step":2}</script>',
            $html,
        );
    }

    public function test_hydrate_closes_script_breakout_via_json_hex(): void
    {
        $html = ( new StoreDirective() )->hydrate('x', ['v' => '</script><b>pwn']);

        // The raw breakout must NOT survive; JSON_HEX_TAG encodes "<" as <.
        self::assertStringNotContainsString('</script><b>', $html);
        self::assertStringContainsString('<', $html);
        self::assertSame(1, substr_count($html, '</script>'));
    }

    public function test_hydrate_escapes_store_name_attribute(): void
    {
        $html = ( new StoreDirective() )->hydrate('a"b', []);

        self::assertStringNotContainsString('data-flute-store="a"b"', $html);
        self::assertStringContainsString('&quot;', $html);
    }
}
