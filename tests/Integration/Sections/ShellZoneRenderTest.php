<?php

declare(strict_types = 1);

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
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneSeeds;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Wire\StudioContentSurface;
use Flute\Core\Template\Template;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\ShellProbeSection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShellZoneRenderTest extends IntegrationTestCase
{
    private const ZONE = 'shell.probe';

    private function boot(?string $seed = null): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));
        $app->get(SectionRegistry::class)->register(ShellProbeSection::class);
        $app->get(ZoneRegistry::class)->register(self::ZONE, 'probe', 'theme');
        ZoneSeeds::register(self::ZONE, $seed ?? self::projectPath('tests/Support/Sections/shell-probe.json'));
        SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();

        return $app;
    }

    public function test_missing_row_renders_seed_without_writing(): void
    {
        $this->boot();

        try {
            $regions = section_zone_regions(self::ZONE);

            self::assertStringContainsString('data-fs-region="start"', $regions['start']);
            self::assertStringContainsString('probe[title=Left]', $regions['start']);
            self::assertStringNotContainsString('Never', $regions['start']);
            self::assertStringContainsString('probe[title=Right]', $regions['end']);
            self::assertSame('', $regions['center']);
            self::assertNull(
                SectionZone::query()->where('key', self::ZONE)->fetchOne(),
                'a GET must not create the row',
            );
        } finally {
            SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();
        }
    }

    public function test_boosted_regions_carry_hx_boost(): void
    {
        $this->boot();
        $regions = section_zone_regions(self::ZONE, ['end']);

        self::assertStringNotContainsString('hx-boost', $regions['start']);
        self::assertStringContainsString('hx-boost="true"', $regions['end']);
    }

    public function test_ensure_zone_persists_the_normalized_seed(): void
    {
        $this->boot();

        try {
            $zone = app(SectionPageService::class)->ensureZone(self::ZONE);

            self::assertSame(['p-left', 'p-never', 'p-crumbs'], array_column($zone->draft['sections'], 'id'));
            self::assertSame($zone->draft, $zone->published);
        } finally {
            SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();
        }
    }

    public function test_oob_marks_the_block_wrapper(): void
    {
        $this->boot();
        $html = section_zone_oob(self::ZONE, 'probe.shell');

        self::assertStringContainsString('<div hx-swap-oob="true" class="fs-shell fs-v-default" id="p-left"', $html);
        self::assertSame('', section_zone_oob(self::ZONE, 'nope.block'));
    }

    public function test_page_document_refuses_shell_blocks(): void
    {
        $this->boot();
        $doc = json_decode(
            (string) file_get_contents(self::projectPath('tests/Support/Sections/shell-probe.json')),
            true,
        );

        app(DocumentNormalizer::class)->normalizeZone($doc); // zones accept them

        try {
            app(DocumentNormalizer::class)->normalize($doc + ['meta' => ['title' => 'x']]);
            self::fail('page accepted a shell block');
        } catch (SectionDocumentException $e) {
            self::assertSame('shell_only', $e->errors['sections.0.type'] ?? null);
        }
    }

    public function test_zone_accepts_and_renders_content_blocks(): void
    {
        $file = self::seedFile([
            ['id' => 'p-left', 'type' => 'probe.shell', 'variant' => 'default', 'settings' => ['region' => 'end']],
            ['id' => 'h-bar', 'type' => 'ui.heading', 'variant' => 'default', 'settings' => ['text' => 'Sale today']],
        ]);
        $this->boot($file);

        try {
            $regions = section_zone_regions(self::ZONE);

            self::assertStringContainsString('Sale today', $regions['start'], 'a content block lands in start');
            self::assertStringContainsString('<section', $regions['start']);
            self::assertStringContainsString('probe[title=Hi]', $regions['end']);
        } finally {
            @unlink($file);
        }
    }

    public function test_a_zone_published_in_this_request_is_what_the_next_render_shows(): void
    {
        $app = $this->boot();
        $service = $app->get(SectionPageService::class);

        try {
            self::assertStringContainsString('probe[title=Left]', section_zone_regions(self::ZONE)['start']);

            $zone = $service->ensureZone(self::ZONE);
            $draft = $zone->draft;
            $draft['sections'] = [[
                'id' => 'p-new',
                'type' => 'probe.shell',
                'variant' => 'default',
                'settings' => ['title' => 'Fresh', 'region' => 'start'],
            ]];
            $revision = $service->saveZoneDraft(self::ZONE, $draft, $zone->revision);
            $service->publishZone(self::ZONE, $revision);

            self::assertStringContainsString('probe[title=Fresh]', section_zone_regions(self::ZONE)['start']);
        } finally {
            SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();
        }
    }

    public function test_seed_is_normalized_like_a_stored_document(): void
    {
        $file = self::seedFile([['id' => 'p-bare', 'type' => 'probe.shell', 'variant' => 'default', 'settings' => []]]);
        $this->boot($file);

        try {
            $before = section_zone_regions(self::ZONE);
            self::assertStringContainsString('probe[title=Hi]', $before['start'], 'the seed gets field defaults');

            app(SectionPageService::class)->ensureZone(self::ZONE);
            self::assertSame($before, section_zone_regions(self::ZONE), 'persisting the seed changes nothing');
        } finally {
            SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();
            @unlink($file);
        }
    }

    public function test_invalid_seed_renders_empty_and_studio_still_opens(): void
    {
        $file = self::seedFile([[
            'id' => 'bad id!',
            'type' => 'probe.shell',
            'variant' => 'default',
            'settings' => [],
        ]]);
        $app = $this->boot($file);
        $actors = [];

        try {
            self::assertNull(ZoneSeeds::of(self::ZONE));
            self::assertSame(['', '', '', ''], array_values(section_zone_regions(self::ZONE)));

            $actors = $this->becomeEditor();
            $state = self::state($this->call($app, 'state', ['zone' => self::ZONE]));
            self::assertSame(self::ZONE, $state['zone']);
            self::assertSame([], $state['blocks']);
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($actors);
            @unlink($file);
        }
    }

    public function test_opening_a_seeded_zone_in_studio_writes_nothing_until_the_first_op(): void
    {
        $app = $this->boot();
        $actors = [];

        try {
            $actors = $this->becomeEditor();
            $state = self::state($this->call($app, 'state', ['zone' => self::ZONE]));
            self::assertSame(['p-left', 'p-never', 'p-crumbs'], array_column($state['blocks'], 'id'));

            self::assertNotNull($app->get(StudioContentSurface::class)->renderFragment(
                StudioContentSurface::FRAGMENT_BLOCK,
                new PageContext(
                    input: ['zone' => self::ZONE, 'section' => 'p-left'],
                    routeParams: [],
                    authorizer: static fn(): bool => true,
                ),
            ));
            $html = (string) $app->get(StudioContentSurface::class)->renderFragment(
                StudioContentSurface::FRAGMENT_ZONE,
                new PageContext(input: ['zone' => self::ZONE], routeParams: [], authorizer: static fn(): bool => true),
            );
            self::assertStringContainsString('probe[title=Left]', $html);
            self::assertNull(SectionZone::query()->where('key', self::ZONE)->fetchOne(), 'opening must not write');

            $after = self::state($this->call($app, 'op', [
                'zone' => self::ZONE,
                'revision' => (int) $state['revision'],
                'op' => 'add',
                'type' => 'rich-text',
            ]));
            self::assertCount(4, $after['blocks']);

            $zone = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertInstanceOf(SectionZone::class, $zone, 'the first op stores the zone');
            self::assertSame(['p-left', 'p-never', 'p-crumbs'], array_column($zone->published['sections'], 'id'));
        } finally {
            user()->clearCurrentUser();
            $this->cleanup($actors);
        }
    }

    private static function seedFile(array $sections): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'seed');
        file_put_contents($file, json_encode(['version' => 3, 'sections' => $sections]));

        return $file;
    }

    private function call(App $app, string $action, array $input): ActionResult
    {
        $surface = $app->get(StudioContentSurface::class);
        $context = new PageContext(input: $input, routeParams: [], authorizer: static fn(): bool => true);
        $descriptor = $surface->actions($context)->get($action);
        self::assertNotNull($descriptor);

        return $descriptor->run($context, static fn(string $class) => $app->get($class));
    }

    private static function state(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === StudioContentSurface::EVENT_STATE) {
                return (array) $operation['payload'];
            }
        }

        self::fail('the surface sent no state');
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
        $role->name = 'phpunit_shell_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Shell Editor';
        $user->email = 'phpunit_shell_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return [$user, $role];
    }

    private function cleanup(array $actors): void
    {
        foreach ([User::class, Role::class] as $class) {
            foreach ($actors as $actor) {
                if ($actor instanceof $class && isset($actor->id)) {
                    $class::query()->where('id', $actor->id)->fetchOne()?->delete();
                }
            }
        }

        SectionZone::query()->where('key', self::ZONE)->fetchOne()?->delete();
    }
}
