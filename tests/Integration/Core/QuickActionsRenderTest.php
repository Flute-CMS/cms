<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** `<x-quick-actions>`: every action is a form the browser posts by itself; flute-ui.js sends the same form. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class QuickActionsRenderTest extends IntegrationTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp('/');
        $this->tmp = sys_get_temp_dir() . '/flute-quick-actions-' . bin2hex(random_bytes(6));
        mkdir($this->tmp, 0o777, true);
        template()->addNamespace('zzprobe', $this->tmp);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
        parent::tearDown();
    }

    public function test_an_action_is_a_form_on_the_wire_address_and_secondary_ones_fold_under_one_menu(): void
    {
        $html = $this->render('row', <<<'BLADE'
            <x-quick-actions surface="probe" :params="['player_id' => 7]" :actions="[
                new \Flute\Core\Players\Values\QuickAction('punish', 'Punish', variant: 'danger', confirm: 'Sure?'),
                new \Flute\Core\Players\Values\QuickAction('grant', 'Grant', secondary: true),
                new \Flute\Core\Players\Values\QuickAction('open', 'Open', url: '/zz-somewhere'),
            ]" />
            BLADE);

        self::assertMatchesRegularExpression(
            '~<form class="quick-action-form" method="post"[^>]*action="[^"]*'
            . preg_quote(route('wire.action'), '~')
            . '\?_surface=probe&_action=punish"[^>]*data-wire-surface="probe" data-wire-action="punish"[^>]*data-wire-confirm="Sure\?"[^>]*>'
            . ' <input type="hidden" name="_csrf_token" value="[^"]+"> <input type="hidden" name="player_id" value="7">'
            . ' <button type="submit" class="button[^"]*button--danger-soft"~',
            $html,
        );
        self::assertMatchesRegularExpression(
            '~data-wire-action="grant"[^>]*>.*?<button type="submit" class="menu-item[^"]*" role="menuitem"~',
            $html,
        );
        self::assertMatchesRegularExpression('~<a [^>]*class="button[^"]*"[^>]*href="[^"]*/zz-somewhere"~', $html);
        self::assertSame(1, substr_count($html, 'data-dropdown-open='));

        self::assertStringNotContainsString('data-dropdown-open=', $this->render('plain', <<<'BLADE'
            <x-quick-actions surface="probe" :actions="[new \Flute\Core\Players\Values\QuickAction('punish', 'Punish')]" />
            BLADE));
    }

    private function render(string $name, string $markup): string
    {
        file_put_contents($this->tmp . '/' . $name . '.blade.php', $markup);

        return (string) preg_replace('/\s+/', ' ', view('zzprobe::' . $name)->render());
    }
}
