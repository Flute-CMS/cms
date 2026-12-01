<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Core\Template\Template;
use Flute\Core\Theme\Authoring\ThemeCheck;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A markup theme on the booted engine, as the assistant's admin request sees it. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MarkupThemeCheckTest extends IntegrationTestCase
{
    public function test_a_module_view_with_a_namespaced_component_compiles_on_an_admin_request(): void
    {
        $this->bootApp('/admin/ai/stream', 'POST');
        $module = sys_get_temp_dir() . '/flute-markup-check-' . bin2hex(random_bytes(4));
        $key = 'zz-t15b-' . bin2hex(random_bytes(3));
        $theme = self::projectPath('app/Themes/' . $key);
        mkdir($module . '/components', 0o775, true);
        mkdir($theme . '/views/modules/zz-comp', 0o775, true);
        file_put_contents($module . '/components/badge.blade.php', '<b>{{ $label }}</b>');
        file_put_contents($module . '/index.blade.php', '<x-zz-comp::badge label="module" />');
        file_put_contents($theme . '/theme.json', '{"name": "T15b probe", "extends": "standard"}');
        file_put_contents(
            $theme . '/views/modules/zz-comp/index.blade.php',
            "@php \$count = 1; @endphp\n<section><x-zz-comp::badge label=\"theme\" :count=\"\$count\" /><x-icon path=\"sl.linear.star\" /></section>",
        );

        try {
            template()->addNamespace('zz-comp', $module);
            $report = ( new ThemeCheck() )->run($key, render: false);

            self::assertTrue($report['ok'], implode("\n", $report['lines']));

            file_put_contents($theme . '/views/modules/zz-comp/index.blade.php', '<x-zz-missing::badge />');
            $broken = ( new ThemeCheck() )->run($key, render: false);

            self::assertFalse($broken['ok']);
            self::assertStringContainsString('zz-missing::badge', implode("\n", $broken['lines']));
        } finally {
            exec('rm -rf ' . escapeshellarg($module) . ' ' . escapeshellarg($theme));
        }
    }

    public function test_module_view_overrides_are_not_registered_on_an_admin_request(): void
    {
        $this->bootApp('/admin/ai/stream', 'POST');
        $template = template();
        $root = sys_get_temp_dir() . '/flute-markup-admin-' . bin2hex(random_bytes(4));
        mkdir($root . '/module', 0o775, true);
        mkdir($root . '/Themes/zz-child/views/modules/zz-adm', 0o775, true);
        file_put_contents($root . '/module/hello.blade.php', 'module');
        file_put_contents($root . '/Themes/zz-child/views/modules/zz-adm/hello.blade.php', 'theme');

        $path = new \ReflectionProperty(Template::class, 'viewsPath');
        $real = $path->getValue($template);

        try {
            $template->addNamespace('zz-adm', $root . '/module');
            $path->setValue($template, $root);
            ( new \ReflectionMethod(Template::class, 'overrideModuleViews') )->invoke($template, ['zz-child']);

            self::assertSame(
                $root . '/module/hello.blade.php',
                $template->getBlade()->__call('getFinder', [])->find('zz-adm::hello'),
            );
        } finally {
            $path->setValue($template, $real);
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
