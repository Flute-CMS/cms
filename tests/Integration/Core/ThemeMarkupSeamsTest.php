<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Runtime\RequestScope;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\Template;
use Flute\Core\Theme\ThemeHealth;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The theme seams on the booted engine: a theme's module view wins in the real finder, owners get the notice. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ThemeMarkupSeamsTest extends IntegrationTestCase
{
    public function test_a_theme_file_under_views_modules_wins_over_the_modules_view(): void
    {
        $this->bootApp('/');
        $template = template();
        $root = sys_get_temp_dir() . '/flute-seams-' . bin2hex(random_bytes(4));
        mkdir($root . '/module', 0o775, true);
        mkdir($root . '/Themes/zz-child/views/modules/zz-seam', 0o775, true);
        file_put_contents($root . '/module/hello.blade.php', 'module');
        file_put_contents($root . '/module/kept.blade.php', 'module-kept');
        file_put_contents($root . '/Themes/zz-child/views/modules/zz-seam/hello.blade.php', 'theme');

        $path = new \ReflectionProperty(Template::class, 'viewsPath');
        $real = $path->getValue($template);

        try {
            $template->addNamespace('zz-seam', $root . '/module');
            $path->setValue($template, $root);
            ( new \ReflectionMethod(Template::class, 'overrideModuleViews') )->invoke($template, ['zz-child']);

            $finder = $template->getBlade()->__call('getFinder', []);
            self::assertSame(
                $root . '/Themes/zz-child/views/modules/zz-seam/hello.blade.php',
                $finder->find('zz-seam::hello'),
            );
            self::assertSame($root . '/module/kept.blade.php', $finder->find('zz-seam::kept'));
        } finally {
            $path->setValue($template, $real);
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function test_a_resident_worker_decides_per_request_and_admin_screens_keep_the_modules_view(): void
    {
        $app = $this->bootApp('/');
        $container = $app->getContainer();
        $template = template();
        $theme = ( new \ReflectionMethod(Template::class, 'getThemeFallbackOrder') )->invoke($template)[0];
        $root = sys_get_temp_dir() . '/flute-seams-' . bin2hex(random_bytes(4));
        $override = "{$root}/Themes/{$theme}/views/modules/zz-seam";
        mkdir($root . '/module', 0o775, true);
        mkdir($override, 0o775, true);
        file_put_contents($root . '/module/hello.blade.php', 'module');
        file_put_contents($override . '/hello.blade.php', 'theme');

        $path = new \ReflectionProperty(Template::class, 'viewsPath');
        $real = $path->getValue($template);
        $finder = $template->getBlade()->__call('getFinder', []);
        $scope = new RequestScope();
        // What the worker does between two requests, for the part under test.
        $visit = static function (string $uri) use ($container, $scope, $finder): array {
            $_SERVER['REQUEST_URI'] = $uri;
            $container->set(FluteRequest::class, FluteRequest::createFromGlobals());
            ( new \ReflectionMethod(RequestScope::class, 'syncModuleOverrides') )->invoke($scope, $container);

            return [basename(dirname($finder->find('zz-seam::hello'))), count($finder->getHints()['zz-seam'])];
        };

        try {
            $template->addNamespace('zz-seam', $root . '/module');
            $path->setValue($template, $root);

            self::assertSame(['zz-seam', 2], $visit('/shop'));
            self::assertSame(['module', 1], $visit('/admin/modules'));
            self::assertSame(['zz-seam', 2], $visit('/shop/cart'));
            self::assertSame(['zz-seam', 2], $visit('/'), 'the same decision adds nothing');
            self::assertSame(['module', 1], $visit('/admin'));
        } finally {
            $path->setValue($template, $real);
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function test_the_switch_back_notice_reaches_the_owners_in_the_sites_language(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $rows = static fn(): array => db()
            ->select('content')
            ->from('notifications')
            ->where('content', 'like', '%zz-broken%')
            ->fetchAll();
        self::assertSame([], $rows());

        try {
            ( new \ReflectionMethod(ThemeHealth::class, 'notify') )->invoke(null, 'standard', 'zz-broken');

            $sent = $rows();
            self::assertNotSame([], $sent, 'every admin.boss user is told');
            self::assertStringNotContainsString('theme_reverted', (string) $sent[0]['content'], 'the key resolves');
            self::assertStringContainsString('standard', (string) $sent[0]['content']);
        } finally {
            db()->delete('notifications')->where('content', 'like', '%zz-broken%')->run();
        }
    }
}
