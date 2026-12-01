<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoreMenuHrefTest extends IntegrationTestCase
{
    public function test_a_menu_link_with_a_script_scheme_is_not_rendered(): void
    {
        $this->bootApp('/admin');
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));

        $html = (string) view('admin::ui.more-menu', [
            'items' => [
                ['label' => 'Site', 'href' => '/admin/settings'],
                ['label' => 'Docs', 'href' => 'https://docs.example.test', 'external' => true],
                ['label' => 'Evil', 'href' => 'javascript:alert(1)'],
                ['label' => 'Evil split', 'href' => "java\tscript:alert(2)"],
                ['label' => 'Evil external', 'href' => 'data:text/html,x', 'external' => true],
                ['label' => 'Run', 'action' => 'doThing'],
            ],
        ])->render();

        self::assertStringContainsString('href="/admin/settings"', $html);
        self::assertStringContainsString('href="https://docs.example.test"', $html);
        self::assertStringContainsString('data-flute-action="doThing"', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('alert(2)', $html);
        self::assertStringNotContainsString('data:text', $html);
    }
}
