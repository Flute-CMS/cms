<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RoutePrecedenceTest extends IntegrationTestCase
{
    public function test_sections_fallback_is_registered_after_wire(): void
    {
        $app = $this->bootApp('/');
        $routes = $app->get(RouterInterface::class)->getRoutes();

        $names = array_keys($routes->all());
        $sections = array_search('sections.fallback', $names, true);

        self::assertNotFalse($sections, 'sections.fallback не зарегистрирован');

        // Wire must register before the /{slug} catch-all, or public wire fragments 404.
        $bootstrap = (string) file_get_contents(self::projectPath('bootstrap/app.php'));
        $wirePos = strpos($bootstrap, 'WireServiceProvider::class)');
        $sectionsPos = strpos($bootstrap, 'serviceProvider(SectionsServiceProvider::class)');
        self::assertNotFalse($wirePos);
        self::assertNotFalse($sectionsPos);
        self::assertLessThan(
            $sectionsPos,
            $wirePos,
            'WireServiceProvider должен стоять в bootstrap раньше SectionsServiceProvider',
        );

        $route = $routes->get('sections.fallback');
        self::assertSame('/{slug}', $route->getPath());
        // (?!home$) keeps the /home redirect from depending on registration order alone.
        self::assertSame('(?!admin$)(?!studio$)(?!wire$)(?!home$)(?!_)[^/]+', $route->getRequirements()['slug']);
    }
}
