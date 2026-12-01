<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Sections\ModuleZones;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Content\ZoneTarget;
use Flute\Core\Modules\Studio\Wire\StudioContentSurface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleZoneRenderTest extends IntegrationTestCase
{
    private const ZONE = 'shop.above';

    private const PUBLISHED_MARKER = 'ZONE-PUBLISHED-51ab';

    private const DRAFT_MARKER = 'ZONE-DRAFT-6c30';

    private const GUEST_MARKER = 'ZONE-GUEST-ONLY-b7f4';

    /** The shop's own boot() is what declares its zones. */
    private function bootShop(): App
    {
        $app = $this->bootApp('/shop');
        ModuleZones::register('shop', 'sections.zones.owners.shop');

        return $app;
    }

    public function test_zone_stored_before_its_owner_registered_still_renders(): void
    {
        $app = $this->bootApp('/shop');
        $app->get(DatabaseConnection::class)->getOrm();

        try {
            self::assertFalse(ModuleZones::has('shop'), 'ядро само не объявляет владельца модуля');
            $this->fill($app, [self::block('z_old0001', self::PUBLISHED_MARKER)], true);

            self::assertStringContainsString(self::PUBLISHED_MARKER, section_zone(self::ZONE));
            self::assertSame('sections.zones.owners.shop', ModuleZones::ownerLabel(self::ZONE));
            self::assertTrue($app->get(ZoneRegistry::class)->has('shop.below'));
            self::assertSame('', section_zone('shop.middle'), 'придуманный слот по-прежнему пуст');
        } finally {
            $this->cleanup();
        }
    }

    public function test_module_zones_are_declared_and_render_published_html(): void
    {
        $app = $this->bootShop();
        $app->get(DatabaseConnection::class)->getOrm();
        $zones = $app->get(ZoneRegistry::class);

        try {
            foreach (ModuleZones::keys() as $key) {
                self::assertTrue($zones->has($key), "зона {$key} должна быть объявлена при загрузке ядра");
            }

            self::assertSame('', section_zone('shop.middle'), 'необъявленная зона молча пуста');
            self::assertSame('', section_zone(self::ZONE), 'до публикации зона ничего не отдаёт');

            $this->fill($app, [self::block('z_pub0001', self::PUBLISHED_MARKER)], true);

            $html = section_zone(self::ZONE);
            self::assertStringContainsString(self::PUBLISHED_MARKER, $html);
            self::assertStringContainsString('data-fs-block="rich-text"', $html);
            self::assertStringNotContainsString('data-fs-zone', $html, 'гостю обёртка редактора не нужна');
        } finally {
            $this->cleanup();
        }
    }

    public function test_block_in_a_zone_respects_visibility(): void
    {
        $app = $this->bootShop();
        $app->get(DatabaseConnection::class)->getOrm();
        $actors = [];

        try {
            $this->fill(
                $app,
                [
                    self::block('z_all00001', self::PUBLISHED_MARKER),
                    self::block('z_guest001', self::GUEST_MARKER) + ['visibility' => ['auth' => 'guest']],
                ],
                true,
            );

            $guest = section_zone(self::ZONE);
            self::assertStringContainsString(self::PUBLISHED_MARKER, $guest);
            self::assertStringContainsString(self::GUEST_MARKER, $guest, 'гость видит блок «только гостям»');

            $actors = $this->becomeEditor();

            $member = section_zone(self::ZONE);
            self::assertStringContainsString(self::PUBLISHED_MARKER, $member);
            self::assertStringNotContainsString(
                self::GUEST_MARKER,
                $member,
                'авторизованный не видит блок «только гостям»',
            );
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($actors);
        }
    }

    public function test_editor_gets_a_zone_canvas_and_the_draft_only_in_edit_mode(): void
    {
        $app = $this->bootShop();
        $app->get(DatabaseConnection::class)->getOrm();
        $actors = [];

        try {
            $this->fill($app, [self::block('z_pub0002', self::PUBLISHED_MARKER)], true);
            $actors = $this->becomeEditor();
            $this->fill($app, [self::block('z_dra0002', self::DRAFT_MARKER)], false);

            $plain = section_zone(self::ZONE);
            self::assertStringContainsString(
                'data-fs-zone="' . self::ZONE . '"',
                $plain,
                'редактору едет полотно зоны',
            );
            self::assertStringContainsString(self::PUBLISHED_MARKER, $plain);
            self::assertStringNotContainsString(self::DRAFT_MARKER, $plain, 'без режима правки видно опубликованное');

            $this->enterEditMode($app);

            $editing = section_zone(self::ZONE);
            self::assertStringContainsString('data-fs-zone="' . self::ZONE . '"', $editing);
            self::assertStringContainsString(self::DRAFT_MARKER, $editing, 'в режиме правки едет черновик');
            self::assertStringNotContainsString(self::PUBLISHED_MARKER, $editing);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($actors);
        }
    }

    public function test_zone_is_edited_through_the_same_surface_with_a_locked_system_block(): void
    {
        $app = $this->bootShop();
        $app->get(DatabaseConnection::class)->getOrm();
        $actors = [];

        try {
            $actors = $this->becomeEditor();
            $surface = $app->get(StudioContentSurface::class);

            $state = self::state($this->call($app, $surface, 'state', ['zone' => self::ZONE]));
            self::assertSame(self::ZONE, $state['zone'], 'состояние адресуется ключом зоны');
            self::assertSame(0, $state['page'], 'зона — не документ страницы');
            self::assertSame([], $state['blocks']);

            $state = self::state($this->call($app, $surface, 'op', [
                'zone' => self::ZONE,
                'revision' => (int) $state['revision'],
                'op' => 'add',
                'type' => 'rich-text',
            ]));
            self::assertCount(1, $state['blocks']);
            self::assertSame('rich-text', $state['blocks'][0]['type']);

            $published = self::state($this->call($app, $surface, 'publish', [
                'zone' => self::ZONE,
                'revision' => (int) $state['revision'],
            ]));
            self::assertSame('published', $published['status']);
            self::assertFalse($published['dirty']);

            $system = ZoneTarget::system(self::ZONE);
            self::assertTrue($system['system'], 'содержимое модуля помечено системным');
            self::assertSame(ZoneTarget::SYSTEM_ID, $system['id']);
            self::assertNotContains(
                ZoneTarget::SYSTEM_ID,
                array_column($published['blocks'], 'id'),
                'системный блок не лежит в документе зоны, поэтому его нечем удалить',
            );

            $unknown = $this->call($app, $surface, 'state', ['zone' => 'shop.middle']);
            self::assertSame(
                StudioContentSurface::STATUS_FAILED,
                self::state($unknown)['status'],
                'необъявленная зона не редактируется',
            );
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($actors);
        }
    }

    public function test_zone_refuses_the_twenty_sixth_block(): void
    {
        $app = $this->bootShop();
        $app->get(DatabaseConnection::class)->getOrm();
        $actors = [];

        try {
            $actors = $this->becomeEditor();
            $service = $app->get(SectionPageService::class);
            $surface = $app->get(StudioContentSurface::class);

            $blocks = [];
            for ($i = 0; $i < DocumentNormalizer::MAX_ZONE_SECTIONS; $i++) {
                $blocks[] = self::block(sprintf('z_full%04d', $i), 'ZONE-FULL-' . $i);
            }

            $this->fill($app, $blocks, false);
            $zone = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertCount(25, $zone->draft['sections']);

            $state = self::state($this->call($app, $surface, 'op', [
                'zone' => self::ZONE,
                'revision' => $zone->revision,
                'op' => 'add',
                'type' => 'rich-text',
            ]));
            self::assertSame(StudioContentSurface::STATUS_FAILED, $state['status'], '26-й блок отклонён');
            self::assertCount(25, $state['blocks'], 'черновик зоны не изменился');

            try {
                $service->saveZoneDraft(
                    self::ZONE,
                    ['version' => 2, 'sections' => array_merge($blocks, [self::block('z_over0001', 'OVER')])],
                    $zone->revision,
                );
                self::fail('запись 26 блоков в зону должна быть отклонена');
            } catch (SectionDocumentException $exception) {
                self::assertSame(['sections' => 'too_many'], $exception->errors);
            }
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($actors);
        }
    }

    private static function block(string $id, string $marker): array
    {
        return [
            'id' => $id,
            'type' => 'rich-text',
            'settings' => ['content' => '<p>' . $marker . '</p>'],
        ];
    }

    private function fill(App $app, array $blocks, bool $publish): void
    {
        $service = $app->get(SectionPageService::class);
        $zone = $service->ensureZone(self::ZONE);
        $revision = $service->saveZoneDraft(self::ZONE, ['version' => 2, 'sections' => $blocks], $zone->revision);

        if ($publish) {
            $service->publishZone(self::ZONE, $revision);
        }
    }

    private function enterEditMode(App $app): void
    {
        $app->bind(FluteRequest::class, FluteRequest::create('/shop?studio=1', 'GET'));
    }

    private function call(App $app, StudioContentSurface $surface, string $action, array $input): ActionResult
    {
        $context = new PageContext(input: $input, routeParams: [], authorizer: static fn(): bool => true);
        $descriptor = $surface->actions($context)->get($action);
        self::assertNotNull($descriptor, "экшен {$action} не зарегистрирован");

        return $descriptor->run($context, static fn(string $class) => $app->get($class));
    }

    private static function state(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === StudioContentSurface::EVENT_STATE) {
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
        $role->name = 'phpunit_zone_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Zone Editor';
        $user->email = 'phpunit_zone_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return [$user, $role];
    }

    private function cleanup(array $actors = []): void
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

        SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();
    }
}
