<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Wire\StudioPagesSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StudioPagesSurfaceTest extends IntegrationTestCase
{
    public function test_create_lists_the_page_and_a_refused_create_leaves_nothing(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $actors = $this->becomeEditor();
        $surface = $app->get(StudioPagesSurface::class);
        $slug = 'e2e-pages-' . uniqid();
        $created = null;

        try {
            $state = self::state($this->call($app, $surface, 'create', ['name' => 'E2E pages', 'slug' => $slug]));
            self::assertSame('created', $state['status']);
            $created = (int) $state['id'];
            self::assertSame('/' . $slug, $state['url']);

            $list = self::state($this->call($app, $surface, 'list', []));
            self::assertSame('ok', $list['status']);
            $row = array_values(array_filter($list['pages'], static fn(array $p): bool => $p['id'] === $created));
            self::assertSame(
                [[
                    'id' => $created,
                    'name' => 'E2E pages',
                    'url' => '/' . $slug,
                    'published' => false,
                    'edited' => false,
                    'home' => false,
                    'shadowed' => false,
                ]],
                $row,
            );

            $count = count(SectionPage::query()->fetchAll());
            $again = self::state($this->call($app, $surface, 'create', ['name' => 'E2E again', 'slug' => $slug]));
            self::assertSame(['invalid', 'slug'], [$again['status'], $again['field']]);
            self::assertCount($count, SectionPage::query()->fetchAll(), 'отказ не оставляет страницу');

            $bad = self::state($this->call($app, $surface, 'create', ['name' => 'E2E bad', 'slug' => 'Bad Slug!']));
            self::assertSame(['invalid', 'slug'], [$bad['status'], $bad['field']]);

            $noName = self::state($this->call($app, $surface, 'create', ['name' => ' ', 'slug' => $slug . '-x']));
            self::assertSame(['invalid', 'name'], [$noName['status'], $noName['field']]);

            $reserved = self::state($this->call($app, $surface, 'create', ['name' => 'E2E admin', 'slug' => 'admin']));
            self::assertSame(['invalid', 'slug'], [$reserved['status'], $reserved['field']]);
            self::assertSame(
                __('studio-editor.pages.errors.reserved'),
                $reserved['message'],
                'зарезервированный адрес — своя причина',
            );
            self::assertCount($count, SectionPage::query()->fetchAll(), 'отказ meta удаляет полусозданную страницу');
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($app, $created, $actors);
        }
    }

    public function test_rows_map_home_to_root_and_slugless_to_empty(): void
    {
        $rows = StudioPagesSurface::rows(
            [
                ['id' => 2, 'name' => 'Б', 'slug' => null, 'draft_slug' => 'news', 'has_published' => false],
                ['id' => 1, 'name' => 'А', 'slug' => 'home', 'draft_slug' => 'home', 'has_published' => true],
                ['id' => 3, 'name' => 'В', 'slug' => null, 'draft_slug' => null, 'has_published' => false],
            ],
            1,
            static fn(): bool => false,
        );

        self::assertSame(
            [
                [1, '/',     true,  true,  true],
                [2, '/news', false, false, false],
                [3, '',      false, false, false],
            ],
            array_map(static fn(array $row): array => [
                $row['id'],
                $row['url'],
                $row['published'],
                $row['home'],
                $row['current'],
            ], $rows),
        );
    }

    private function call(App $app, StudioPagesSurface $surface, string $action, array $input): ActionResult
    {
        $context = new PageContext(input: $input, routeParams: [], authorizer: static fn(): bool => true);
        $descriptor = $surface->actions($context)->get($action);
        self::assertNotNull($descriptor, "экшен {$action} не зарегистрирован");

        return $descriptor->run($context, static fn(string $class) => $app->get($class));
    }

    private static function state(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === StudioPagesSurface::EVENT_STATE) {
                return (array) $operation['payload'];
            }
        }

        self::fail('поверхность не отдала состояние');
    }

    /** @return array{0: User, 1: Role} */
    private function becomeEditor(): array
    {
        $permission = Permission::query()->where(['name' => EditTarget::PERMISSION])->fetchOne();
        if (!$permission instanceof Permission) {
            $permission = new Permission();
            $permission->name = EditTarget::PERMISSION;
            $permission->desc = EditTarget::PERMISSION;
            $permission->save();
        }

        $role = new Role();
        $role->name = 'phpunit_pages_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Pages Editor';
        $user->email = 'phpunit_pages_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return [$user, $role];
    }

    private function cleanup(App $app, ?int $pageId, array $actors): void
    {
        foreach ($actors as $actor) {
            if ($actor instanceof User && isset($actor->id)) {
                User::query()->where('id', $actor->id)->fetchOne()?->delete();
            }
        }
        foreach ($actors as $actor) {
            if ($actor instanceof Role && isset($actor->id)) {
                Role::query()->where('id', $actor->id)->fetchOne()?->delete();
            }
        }
        if ($pageId !== null) {
            SectionPage::query()->where('id', $pageId)->fetchOne()?->delete();
        }

        $app->get(SlugMap::class)->invalidate();
    }
}
