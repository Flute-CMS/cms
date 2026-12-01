<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Inserts;

use Flute\Core\Modules\Studio\Inserts\ViewTrail;
use Flute\Core\Template\Blade;
use Flute\Core\Template\FluteBladeApplication as Container;
use Flute\Tests\Support\FluteTestCase;

final class ViewTrailInstallTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/flute-view-trail-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/views', 0o777, true);
        @mkdir($this->tmp . '/cache', 0o777, true);
        file_put_contents($this->tmp . '/views/card.blade.php', '<div class="card">x</div>');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmp . '/*/*') ?: []);
        @rmdir($this->tmp . '/views');
        @rmdir($this->tmp . '/cache');
        @rmdir($this->tmp);
    }

    public function test_a_canvas_request_after_a_plain_one_still_gets_the_marking_engine(): void
    {
        $blade = new Blade([$this->tmp . '/views'], $this->tmp . '/cache', new Container());
        $trail = new ViewTrail();

        $trail->install($blade);
        $trail->install($blade, static fn(): bool => true);

        self::assertStringContainsString(ViewTrail::ATTR . '="card"', $blade->render('card'));
        self::assertSame(['card'], $trail->names());
    }

    public function test_installing_on_every_request_hooks_the_blade_once(): void
    {
        $blade = new Blade([$this->tmp . '/views'], $this->tmp . '/cache', new Container());
        $trail = new ViewTrail();
        $calls = 0;

        $trail->install($blade, static function () use (&$calls): bool {
            $calls++;

            return false;
        });
        $trail->install($blade, static fn(): bool => true);

        self::assertStringNotContainsString(ViewTrail::ATTR, $blade->render('card'));
        self::assertSame(1, $calls);
    }
}
