<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\LegacyWidgetSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Opaque legacy payload; the old WidgetManager is called only from inside this section.
 * Studio shows it read-only as a placeholder; a missing widget fails soft.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyWidgetSectionTest extends IntegrationTestCase
{
    private const WIDGET = 'FixtureLegacy';

    public function test_registered_with_compat_contract(): void
    {
        $app = $this->bootApp('/');
        $registry = $app->get(SectionRegistry::class);

        self::assertTrue($registry->has('legacy-widget'), 'legacy-widget не зарегистрирован');
        $sectionClass = $registry->get('legacy-widget');
        self::assertSame(LegacyWidgetSection::class, $sectionClass);

        $meta = $sectionClass::meta();
        self::assertTrue($sectionClass::opaqueSettings(), 'opaque payload контракт');
        self::assertSame(DataPolicy::EDITOR_PLACEHOLDER, $meta->dataPolicy->editorMode, 'в Studio — placeholder');
        self::assertSame(0, $meta->dataPolicy->ttl, 'user/widget-specific вывод не должен попадать в data-cache');
        self::assertTrue($meta->dataPolicy->failSoft);
        self::assertContains('default', $sectionClass::variants());
    }

    public function test_public_render_executes_legacy_widget_with_settings(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->registerFixtureWidget($app);
        FixtureLegacyWidget::$renders = 0;

        $renderer = new SectionRenderer($app->get(SectionRegistry::class));
        $doc = [
            'sections' => [
                [
                    'id' => 'lw_1',
                    'type' => 'legacy-widget',
                    'settings' => ['widget' => self::WIDGET, 'settings' => ['text' => 'HELLO-LEGACY']],
                ],
            ],
        ];

        $html = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
        self::assertSame(1, FixtureLegacyWidget::$renders, 'widget вызван ровно один раз');
        self::assertStringContainsString('FIXTURE-WIDGET:HELLO-LEGACY', $html);
        self::assertStringContainsString('fs-legacy-widget', $html);
    }

    public function test_missing_widget_is_fail_soft(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        $renderer = new SectionRenderer($app->get(SectionRegistry::class));
        $doc = [
            'sections' => [
                [
                    'id' => 'lw_2',
                    'type' => 'legacy-widget',
                    'settings' => ['widget' => 'NoSuchWidget', 'settings' => []],
                ],
            ],
        ];

        $html = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
        self::assertStringNotContainsString('FIXTURE-WIDGET', $html);
        self::assertStringNotContainsString('Fatal', $html);

        $preview = $renderer->render($doc, new SectionContext(SectionContext::MODE_PREVIEW));
        self::assertStringContainsString('fs-legacy-widget__missing', $preview);
    }

    public function test_preview_uses_placeholder_and_does_not_execute_widget(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->registerFixtureWidget($app);
        FixtureLegacyWidget::$renders = 0;

        $renderer = new SectionRenderer($app->get(SectionRegistry::class));
        $doc = [
            'sections' => [
                [
                    'id' => 'lw_3',
                    'type' => 'legacy-widget',
                    'settings' => ['widget' => self::WIDGET, 'settings' => ['text' => 'X']],
                ],
            ],
        ];

        $html = $renderer->render($doc, new SectionContext(SectionContext::MODE_PREVIEW));
        self::assertSame(0, FixtureLegacyWidget::$renders, 'живой виджет в превью не дёргаем');
        self::assertStringContainsString(self::WIDGET, $html, 'плейсхолдер показывает имя виджета');
        self::assertStringContainsString('fs-legacy-widget__placeholder', $html);
    }

    public function test_block_conditions_gate_the_widget(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->registerFixtureWidget($app);
        $renderer = new SectionRenderer($app->get(SectionRegistry::class));
        $user = null;

        try {
            $doc = [
                'sections' => [
                    [
                        'id' => 'lw_4',
                        'type' => 'legacy-widget',
                        'settings' => [
                            'widget' => self::WIDGET,
                            'settings' => ['text' => 'GATED'],
                            'conditions' => ['auth' => 'guest'],
                        ],
                    ],
                ],
            ];

            $anon = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringContainsString('FIXTURE-WIDGET:GATED', $anon, 'guest-условие: аноним видит');

            $user = $this->makeUser('cond');
            $this->actAs($user);
            $authed = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringNotContainsString('FIXTURE-WIDGET', $authed, 'guest-условие: авторизованный не видит');

            $doc['sections'][0]['settings']['conditions'] = ['auth' => 'auth'];
            $authed2 = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringContainsString('FIXTURE-WIDGET:GATED', $authed2, 'auth-условие: авторизованный видит');

            user()->clearCurrentUser();
            $anon2 = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringNotContainsString('FIXTURE-WIDGET', $anon2, 'auth-условие: аноним не видит');

            $doc['sections'][0]['settings']['conditions'] = ['device' => 'mobile'];
            $app->bind(FluteRequest::class, FluteRequest::create('/x', 'GET'));
            $desktop = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringNotContainsString('FIXTURE-WIDGET', $desktop, 'device=mobile: desktop не видит');

            $app->bind(FluteRequest::class, FluteRequest::create(
                '/x',
                'GET',
                [],
                [],
                [],
                ['HTTP_USER_AGENT' => 'iPhone'],
            ));
            $mobile = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringContainsString('FIXTURE-WIDGET:GATED', $mobile, 'device=mobile: mobile видит');
        } finally {
            user()->clearCurrentUser();
            if ($user instanceof User && isset($user->id)) {
                User::query()->where('id', $user->id)->fetchOne()?->delete();
            }
        }
    }

    public function test_block_permissions_gate_the_widget(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->registerFixtureWidget($app);
        $renderer = new SectionRenderer($app->get(SectionRegistry::class));
        $permName = 'phpunit.widget.perm';
        $plain = null;
        $vip = null;
        $role = null;

        try {
            $permission = $this->ensurePermission($permName);
            $doc = [
                'sections' => [
                    [
                        'id' => 'lw_5',
                        'type' => 'legacy-widget',
                        'settings' => [
                            'widget' => self::WIDGET,
                            'settings' => ['text' => 'PERM'],
                            'permissions' => [$permName],
                        ],
                    ],
                ],
            ];

            $anon = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
            self::assertStringNotContainsString('FIXTURE-WIDGET', $anon, 'аноним без permission не видит');

            $plain = $this->makeUser('plain');
            $this->actAs($plain);
            self::assertStringNotContainsString('FIXTURE-WIDGET', $renderer->render(
                $doc,
                new SectionContext(SectionContext::MODE_PUBLIC),
            ));

            $role = $this->makeRole('wvip', [$permission]);
            $vip = $this->makeUser('wvip', [$role]);
            $this->actAs($vip);
            self::assertStringContainsString(
                'FIXTURE-WIDGET:PERM',
                $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC)),
                'any-match permission — видит',
            );
        } finally {
            user()->clearCurrentUser();
            foreach (array_filter([$plain, $vip]) as $user) {
                User::query()->where('id', $user->id)->fetchOne()?->delete();
            }
            if ($role instanceof Role && isset($role->id)) {
                Role::query()->where('id', $role->id)->fetchOne()?->delete();
            }
        }
    }

    public function test_opaque_payload_survives_save_round_trip(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $page = null;

        $payload = [
            'widget' => 'UsersOnline',
            'settings' => ['nested' => ['deep' => ['x' => 1]], 'junk' => 'kept'],
            'conditions' => ['auth' => 'guest', 'device' => 'mobile'],
            'permissions' => ['some.perm'],
        ];

        try {
            $page = $service->create('Legacy');
            $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Legacy', 'slug' => null, 'seo' => ['description' => '']],
                    'sections' => [
                        ['id' => 'lw_6', 'type' => 'legacy-widget', 'settings' => $payload],
                    ],
                ],
                0,
            );

            $fresh = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame($payload, $fresh->draft['sections'][0]['settings'], 'opaque payload не режется схемой');
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    /* ------------------------------------------------------------------ */

    private function registerFixtureWidget(\Flute\Core\App $app): void
    {
        $widgets = $app->get(WidgetManager::class);
        $widgets->registerWidget(self::WIDGET, FixtureLegacyWidget::class);
    }

    /**
     * setCurrentUser does not reset UserService's permissionsCache: clear it explicitly when the actor changes.
     */
    private function actAs(User $user): void
    {
        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }

    private function makeUser(string $suffix, array $roles = []): User
    {
        $user = new User();
        $user->name = 'PHPUnit LegacyWidget ' . $suffix;
        $user->email = 'phpunit_lw_' . $suffix . '_' . bin2hex(random_bytes(3)) . '@example.test';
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
        $role->name = 'phpunit_lw_' . $suffix . '_' . bin2hex(random_bytes(3));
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
}
