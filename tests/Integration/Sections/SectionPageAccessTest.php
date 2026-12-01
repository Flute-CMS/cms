<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Access follows legacy Page parity: guests-only 403s members, logged-in-only redirects guests to /login,
 * permissions are any-match with an admin.boss bypass.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionPageAccessTest extends IntegrationTestCase
{
    private const MARKER = 'ACCESS-MARKER-7f3d2';

    public function test_guests_only_page_forbids_logged_in_users(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app, 'guests-only');
        $user = null;

        try {
            $this->setAccess($page, guests: true);

            $anon = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(200, $anon->getStatusCode(), 'гости-only страница видна анониму');
            self::assertStringContainsString(self::MARKER, (string) $anon->getContent());

            $user = $this->makeUser('guestsonly');
            $this->actAs($user);
            $authed = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(403, $authed->getStatusCode(), 'legacy parity: авторизованному — 403');
            self::assertStringNotContainsString(self::MARKER, (string) $authed->getContent());
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $user ? [$user] : []);
        }
    }

    public function test_logged_in_only_page_redirects_guests_to_login(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app, 'members-only');
        $user = null;

        try {
            $this->setAccess($page, loggedIn: true);

            $anon = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(302, $anon->getStatusCode(), 'legacy parity: анонима редиректит');
            self::assertStringContainsString('/login', (string) $anon->headers->get('Location'));

            $user = $this->makeUser('membersonly');
            $this->actAs($user);
            $authed = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(200, $authed->getStatusCode());
            self::assertStringContainsString(self::MARKER, (string) $authed->getContent());
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, $user ? [$user] : []);
        }
    }

    public function test_permission_gated_page_any_match_and_boss_bypass(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app, 'perm-gated');
        $permName = 'phpunit.page.access';
        $plain = null;
        $vip = null;
        $boss = null;
        $role = null;
        $bossRole = null;

        try {
            $permission = $this->ensurePermission($permName);
            $this->setAccess($page, permissions: [$permName]);

            $anon = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(403, $anon->getStatusCode(), 'аноним без permission — 403');

            $plain = $this->makeUser('plain');
            $this->actAs($plain);
            self::assertSame(403, $this->dispatch($app, '/' . $page->slug)->getStatusCode());

            $role = $this->makeRole('vip', [$permission]);
            $vip = $this->makeUser('vip', [$role]);
            $this->actAs($vip);
            $vipResponse = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(200, $vipResponse->getStatusCode(), 'any-match permission — доступ');
            self::assertStringContainsString(self::MARKER, (string) $vipResponse->getContent());

            // admin.boss bypasses without the explicit permission (middleware parity)
            $bossRole = $this->makeRole('boss', [$this->ensurePermission('admin.boss')]);
            $boss = $this->makeUser('boss', [$bossRole]);
            $this->actAs($boss);
            self::assertSame(200, $this->dispatch($app, '/' . $page->slug)->getStatusCode());
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $page, array_filter([$plain, $vip, $boss]), array_filter([$role, $bossRole]));
        }
    }

    public function test_public_page_is_unaffected_by_access_columns(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $page = $this->publishPage($app, 'wide-open');

        try {
            $response = $this->dispatch($app, '/' . $page->slug);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString(self::MARKER, (string) $response->getContent());
        } finally {
            $this->cleanup($app, $page);
        }
    }

    private function publishPage(\Flute\Core\App $app, string $name): SectionPage
    {
        $service = $app->get(SectionPageService::class);
        $slug = 'access-' . bin2hex(random_bytes(4));
        $page = $service->create($name);
        $rev = $service->saveDraft(
            $page->id,
            [
                'version' => 1,
                'meta' => ['title' => $name, 'slug' => $slug, 'seo' => ['description' => '']],
                'sections' => [
                    [
                        'id' => 's_access1',
                        'type' => 'rich-text',
                        'settings' => ['content' => '<p>' . self::MARKER . '</p>'],
                    ],
                ],
            ],
            0,
        );
        $service->publish($page->id, $rev);

        $fresh = SectionPage::query()->where('id', $page->id)->fetchOne();
        self::assertInstanceOf(SectionPage::class, $fresh);

        return $fresh;
    }

    private function setAccess(
        SectionPage $page,
        bool $guests = false,
        bool $loggedIn = false,
        ?array $permissions = null,
    ): void {
        $page->visibleOnlyForGuests = $guests;
        $page->visibleOnlyForLoggedIn = $loggedIn;
        $page->permissions = $permissions;
        $page->saveOrFail();
    }

    /**
     * setCurrentUser does not reset UserService's permissionsCache: clear it explicitly when the actor changes,
     * or rights stick from the previous user.
     */
    private function actAs(User $user): void
    {
        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }

    private function makeUser(string $suffix, array $roles = []): User
    {
        $user = new User();
        $user->name = 'PHPUnit Access ' . $suffix;
        $user->email = 'phpunit_access_' . $suffix . '_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        foreach ($roles as $role) {
            $user->addRole($role);
        }
        $user->save();

        return $user;
    }

    private function makeRole(string $suffix, array $permissions): Role
    {
        $role = new Role();
        $role->name = 'phpunit_access_' . $suffix . '_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        foreach ($permissions as $permission) {
            $role->addPermission($permission);
        }
        $role->save();

        return $role;
    }

    private function ensurePermission(string $name): Permission
    {
        $existing = Permission::query()->where(['name' => $name])->fetchOne();
        if ($existing instanceof Permission) {
            return $existing;
        }

        $permission = new Permission();
        $permission->name = $name;
        $permission->desc = $name;
        $permission->save();

        return $permission;
    }

    private function dispatch(\Flute\Core\App $app, string $uri)
    {
        $request = FluteRequest::create($uri, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    private function cleanup(\Flute\Core\App $app, ?SectionPage $page, array $users = [], array $roles = []): void
    {
        foreach ($users as $user) {
            if ($user instanceof User && isset($user->id)) {
                User::query()->where('id', $user->id)->fetchOne()?->delete();
            }
        }
        foreach ($roles as $role) {
            if ($role instanceof Role && isset($role->id)) {
                Role::query()->where('id', $role->id)->fetchOne()?->delete();
            }
        }
        if ($page !== null && isset($page->id)) {
            SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
        }
        $app->get(SlugMap::class)->invalidate();
    }
}
