<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\PageContext;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A `lazy` actions menu asks no provider while the page is drawn; its items come from the surface when opened. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class QuickActionMenuTest extends IntegrationTestCase
{
    public function test_a_lazy_menu_asks_nothing_up_front_and_the_menu_fragment_draws_the_items(): void
    {
        $this->bootApp('/');
        $asked = new \ArrayObject();
        $surface = new QuickActionSurface('zz.actions', static function (PageContext $ctx) use ($asked): array {
            $asked[] = $ctx->input('user');

            return (
                (int) $ctx->input('user') === 0
                    ? []
                    : [
                        [
                            'action' => new QuickAction('zz.second', 'Second', url: '/zz/second', order: 2),
                            'run' => static fn(): null => null,
                        ],
                        [
                            'action' => new QuickAction('zz.first', 'First', url: '/zz/first', order: 1),
                            'run' => static fn(): null => null,
                        ],
                    ]
            );
        });

        $tmp = sys_get_temp_dir() . '/flute-qa-menu-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0o777, true);
        template()->addNamespace('zzqa', $tmp);
        file_put_contents($tmp . '/probe.blade.php', <<<'BLADE'
            <x-quick-actions surface="zz.actions" :params="['user' => 7, 'place' => 'post']" :menu="true" lazy label="Menu" />
            BLADE);

        $page = (string) view('zzqa::probe');
        self::assertSame([], $asked->getArrayCopy(), 'drawing the page asked the surface');
        self::assertStringContainsString('_fragment=menu&amp;user=7&amp;place=post', $page);
        self::assertStringContainsString('hx-trigger="click once"', $page);

        $menu = (string) $surface->renderFragment(QuickActionSurface::MENU, PageContext::permissive([
            '_surface' => 'zz.actions',
            'user' => 7,
            'place' => 'post',
            'request_id' => 'forged',
        ]));
        self::assertLessThan(strpos($menu, '/zz/second'), strpos($menu, '/zz/first'), 'items keep their order');
        self::assertStringContainsString('role="menuitem"', $menu);

        $empty = (string) $surface->renderFragment(QuickActionSurface::MENU, PageContext::permissive(['user' => 0]));
        self::assertStringContainsString((string) __('def.no_actions'), $empty);
    }
}
