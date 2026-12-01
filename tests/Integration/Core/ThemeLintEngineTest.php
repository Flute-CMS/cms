<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Theme\Authoring\ThemeLint;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The theme lint on the booted engine: the app's own directives compile, and what they write is judged. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ThemeLintEngineTest extends IntegrationTestCase
{
    public function test_the_arguments_of_the_engines_directives_are_judged_as_code(): void
    {
        $this->bootApp();

        foreach ([
            "@at(exec_like('id'))" => 'exec_like()',
            "@asset(exec_like('id'))" => 'exec_like()',
            "@t(exec_like('id'))" => 'exec_like()',
            "@consent(exec_like('id')) x @endconsent" => 'exec_like()',
            "@store('x', exec_like('id'))" => 'exec_like()',
            "@can(exec_like('id')) x @endcan" => 'exec_like()',
            // It compiles a template out of the name it is given while the page renders.
            '<x-dynamic-component :component="$name" />' => 'DynamicComponent::resolve()',
            // The same PHP the directives write, written by hand.
            "{{ app('Flute\\Core\\Template\\TemplateAssets')->assetFunction('x') }}" => 'app() is available',
            "{!! \\Flute\\Core\\Legal\\CookieConsent::defer('', 'x', true) !!}" => 'CookieConsent::defer()',
            "{!! \\Illuminate\\Support\\Facades\\Blade::check('auth') !!}" => 'Blade::check()',
        ] as $source => $why) {
            self::assertStringContainsString(
                $why,
                implode(' | ', ThemeLint::issuesOf('views/x.blade.php', $source)),
                $source,
            );
        }

        $view =
            "@at('assets/x.css') @t('def.home') <script @nonce></script> @auth a @endauth @guest b @endguest\n"
            . "@can('admin') c @endcan @consent('analytics') <script @nonce></script> @endconsent\n"
            . '<x-icon path="sl.linear.star" /> <x-button :href="url(\'/x\')">Go</x-button>';

        self::assertSame([], ThemeLint::issuesOf('views/x.blade.php', $view));
    }

    public function test_every_generated_theme_passes_on_the_engines_compiler(): void
    {
        $this->bootApp();
        $failed = [];

        foreach (glob(self::projectPath('app/Themes/*'), GLOB_ONLYDIR) ?: [] as $theme) {
            if (basename($theme) !== 'standard' && is_file($theme . '/theme.json')) {
                array_push($failed, ...ThemeLint::check($theme));
            }
        }

        self::assertSame([], $failed);
    }
}
