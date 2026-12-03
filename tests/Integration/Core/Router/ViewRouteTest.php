<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Router;

use Flute\Core\Modules\Sections\Services\SectionRouteBinder;
use Flute\Core\Router\Router;
use Flute\Core\Router\ViewController;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ViewRouteTest extends IntegrationTestCase
{
    public function test_a_one_segment_view_page_is_not_shadowed_by_the_page_fallback(): void
    {
        $this->bootApp();
        Router::$deferTables = false;
        try {
            $router = new Router(\app()->getContainer());
            $router->view('/zz-page', 'example::zz-page');
            ( new SectionRouteBinder() )->register($router);

            [$first] = ( new ReflectionMethod(Router::class, 'matchTables') )->invoke($router, false);
            $matched = ( new UrlMatcher($first, new RequestContext()) )->match('/zz-page');
        } finally {
            Router::$deferTables = null;
        }

        self::assertSame([ViewController::class, 'show'], $matched['_controller']);
        self::assertSame('example::zz-page', $matched['view']);
    }
}
