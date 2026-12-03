<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Closure;
use Flute\Admin\Packages\Pages\Support\PageWriter;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Page\Middlewares\PagePermissionsMiddleware;
use Flute\Core\Modules\Page\Services\PageManager;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\UserService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PagePermissionsCacheTest extends IntegrationTestCase
{
    public function test_guest_is_refused_right_after_the_page_gets_a_permission(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $id = bin2hex(random_bytes(4));
        $created = [];

        try {
            $page = new Page();
            $page->route = '/phpunit-perm-' . $id;
            $page->title = 'Permissions cache';
            $page->saveOrFail();
            $created[] = $page;
            cache()->deleteImmediately('flute.pages.all');

            self::assertSame(Response::HTTP_OK, $this->guestStatus($page->route));

            $created = array_merge($created, $this->signIn('admin.pages', $id));
            ( new PageWriter() )->applyAccess($page, false, false, ['admin.pages']);
            user()->clearCurrentUser();

            self::assertSame(Response::HTTP_FORBIDDEN, $this->guestStatus($page->route));
        } finally {
            user()->clearCurrentUser();
            foreach (array_reverse($created) as $entity) {
                $entity->delete();
            }
            cache()->deleteImmediately('flute.pages.all');
        }
    }

    public function test_editor_save_keeps_a_restriction_the_editor_does_not_hold(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $id = bin2hex(random_bytes(4));
        $created = [];

        try {
            $boss = Permission::query()->where(['name' => 'admin.boss'])->fetchOne();
            self::assertInstanceOf(Permission::class, $boss);

            $page = new Page();
            $page->route = '/phpunit-keep-' . $id;
            $page->title = 'Kept restriction';
            $page->addPermission($boss);
            $page->saveOrFail();
            $created[] = $page;

            $created = array_merge($created, $this->signIn('admin.pages', $id));
            ( new PageWriter() )->applyAccess($page, false, false, ['admin.pages']);

            $names = array_map(static fn(Permission $p): string => $p->name, Page::findByPK($page->id)->permissions);
            sort($names);
            self::assertSame(['admin.boss', 'admin.pages'], $names);
        } finally {
            user()->clearCurrentUser();
            foreach (array_reverse($created) as $entity) {
                $entity->delete();
            }
            cache()->deleteImmediately('flute.pages.all');
        }
    }

    private function guestStatus(string $route): int
    {
        ( new ReflectionProperty(PageManager::class, 'pagesLoaded') )->setValue(null, false);
        new PageManager(
            app(RouterInterface::class),
            app(FluteRequest::class),
            app(UserService::class),
            app(LoggerInterface::class),
            app(WidgetManager::class),
        );

        $row =
            array_values(array_filter(
                (array) cache()->get('flute.pages.all', []),
                static fn(array $page): bool => ( $page['route'] ?? null ) === $route,
            ))[0] ?? null;
        self::assertIsArray($row, 'the page is in the cached route map');

        $pass = Closure::fromCallable(static fn(): Response => new Response('', Response::HTTP_OK));

        try {
            return (new PagePermissionsMiddleware())
                ->handle(app(FluteRequest::class), $pass, ...$row['permissions'])
                ->getStatusCode();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    }

    /** @return list<Role|User> */
    private function signIn(string $permissionName, string $id): array
    {
        $permission = Permission::query()->where(['name' => $permissionName])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_page_perm_' . $id;
        $role->priority = 5;
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Page Permissions';
        $user->email = 'phpunit_page_perm_' . $id . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return [$role, $user];
    }
}
