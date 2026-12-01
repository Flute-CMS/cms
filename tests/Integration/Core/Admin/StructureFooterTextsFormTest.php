<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\MainSettings\Services\CoreSettingsProvider;
use Flute\Admin\Packages\Structure\Pages\StructurePage;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StructureFooterTextsFormTest extends IntegrationTestCase
{
    public function test_the_footer_texts_form_posts_to_the_settings_page(): void
    {
        $this->bootApp('/admin/structure/footer');
        $registry = new SettingsRegistry();
        ( new CoreSettingsProvider() )->register($registry);
        app()->bind(SettingsRegistry::class, $registry);
        $catalog = app(PermissionRegistry::class)->names();
        $ctx = new PageContext([], [], static fn(array $p): bool => array_diff($p, $catalog) === []);

        $form = null;
        $walk = static function (Component $node) use (&$walk, &$form): void {
            if ($node->getId() === 'settings-footer-form') {
                $form = $node;
            }
            foreach ($node->getChildren() as $child) {
                $walk($child);
            }
        };
        foreach ((new StructurePage())
            ->schema($ctx)
            ->components() as $component) {
            $walk($component);
        }

        self::assertNotNull($form, 'the footer texts form is on the page');
        $path = (string) parse_url((string) $form->getProp('action'), PHP_URL_PATH);
        $routes = (string) file_get_contents(self::projectPath(
            'app/Core/Modules/Admin/Packages/MainSettings/routes.php',
        ));
        self::assertSame(1, preg_match("/Router::page\\('([^']+)', SettingsPage::class\\)/", $routes, $declared));
        self::assertSame($declared[1], $path, 'the form posts to the page that handles saveSection');
    }
}
