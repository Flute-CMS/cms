<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Redirects;

use Flute\Admin\Packages\Redirects\Pages\RedirectListPage;
use Flute\Admin\UI\PageContext;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/** Every redirect action opens to a holder of admin.redirects and stays shut without it. */
final class RedirectActionsGatingTest extends FluteTestCase
{
    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return [
            'clear cache' => ['clearRedirectsCache'],
            'create' => ['createRedirect'],
            'open edit' => ['openEditRedirect'],
            'delete' => ['deleteRedirect'],
            'bulk delete' => ['bulkDeleteRedirects'],
        ];
    }

    #[DataProvider('actions')]
    public function test_action_needs_the_redirects_permission(string $action): void
    {
        $page = ( new ReflectionClass(RedirectListPage::class) )->newInstanceWithoutConstructor();
        $descriptor = $page->actions(PageContext::permissive())->get($action);

        self::assertNotNull($descriptor, "{$action} is not registered");
        self::assertTrue($descriptor->isAuthorized($this->holding('admin.redirects')));
        self::assertFalse($descriptor->isAuthorized($this->holding('admin.pages')));
    }

    private function holding(string $granted): PageContext
    {
        return new PageContext([], [], static fn(array $asked): bool => array_diff($asked, [$granted]) === []);
    }
}
