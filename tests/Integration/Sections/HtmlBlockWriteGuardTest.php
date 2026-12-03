<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Starters\StarterWrites;
use Flute\Core\Modules\Studio\Wire\StudioInsertsSurface;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HtmlBlockWriteGuardTest extends IntegrationTestCase
{
    private const ZONE = 'demo.above';

    /** @var list<User|Role> */
    private array $created = [];

    public function test_only_the_right_holder_changes_html_code_whoever_calls_the_service(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $page = null;
        session()->set(ElevationService::PROVED_KEY, time());

        try {
            $this->signIn(true);
            $page = $service->create('Html guard');
            $revision = $service->saveDraft($page->id, self::page([self::html('<b>boss</b>')]), $page->revision);

            $this->signIn(false);
            $revision = $service->saveDraft(
                $page->id,
                self::page([self::html('<b>boss</b>'), self::hero('Edited elsewhere')]),
                $revision,
            );
            self::assertStringContainsString('<b>boss</b>', (string) self::draftOf($page->id));

            self::assertRefused(static fn() => $service->saveDraft(
                $page->id,
                self::page([self::html('<i>x</i>')]),
                $revision,
            ));
            self::assertRefused(static fn() => $service->saveDraft(
                $page->id,
                self::page([self::html('<b>boss</b>'), self::html('<b>boss</b>', 'html02')]),
                $revision,
            ));

            $zone = $service->ensureZone(self::ZONE);
            self::assertRefused(static fn() => $service->saveZoneDraft(
                self::ZONE,
                ['version' => 1, 'sections' => [self::html('<i>x</i>')]],
                $zone->revision,
            ));

            $this->signIn(true);
            $service->saveDraft($page->id, self::page([self::html('<i>boss again</i>')]), $revision);
            self::assertStringContainsString('<i>boss again</i>', (string) self::draftOf($page->id));
        } finally {
            session()->remove(ElevationService::PROVED_KEY);
            user()->clearCurrentUser();
            db()->delete('section_zones', ['key' => self::ZONE])->run();
            if ($page !== null) {
                db()->delete('section_pages', ['id' => $page->id])->run();
            }
            foreach (array_reverse($this->created) as $entity) {
                $entity->delete();
            }
        }
    }

    public function test_the_right_holder_changes_html_code_only_with_a_confirmed_login(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $page = null;
        config()->set('auth.step_up_enabled', true);

        try {
            $this->signIn(true);
            session()->set(ElevationService::PROVED_KEY, time());
            $page = $service->create('Html guard');
            $revision = $service->saveDraft($page->id, self::page([self::html('<b>boss</b>')]), $page->revision);

            session()->remove(ElevationService::PROVED_KEY);
            $revision = $service->saveDraft(
                $page->id,
                self::page([self::html('<b>boss</b>'), self::hero('Moved, not changed')]),
                $revision,
            );

            foreach ([
                static fn() => $service->saveDraft($page->id, self::page([self::html('<i>x</i>')]), $revision),
                static fn() => $service->publish($page->id, $revision),
            ] as $n => $write) {
                try {
                    $write();
                    self::fail('HTML code went through without a confirmed login, case ' . $n);
                } catch (ElevationRequiredException) {
                    self::assertTrue(true);
                }
            }

            session()->set(ElevationService::PROVED_KEY, time());
            self::assertSame($revision + 1, $service->saveDraft(
                $page->id,
                self::page([self::html('<i>x</i>')]),
                $revision,
            ));
        } finally {
            config()->set('auth.step_up_enabled', false);
            session()->remove(ElevationService::PROVED_KEY);
            user()->clearCurrentUser();
            if ($page !== null) {
                db()->delete('section_pages', ['id' => $page->id])->run();
            }
            foreach (array_reverse($this->created) as $entity) {
                $entity->delete();
            }
        }
    }

    public function test_a_starter_rollback_brings_back_html_code_it_removed_for_a_plain_editor(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $page = null;
        session()->set(ElevationService::PROVED_KEY, time());

        try {
            $this->signIn(true);
            $page = $service->create('Html guard');
            $before = self::page([self::html('<b>boss</b>')]);
            $revision = $service->saveDraft($page->id, $before, $page->revision);

            $this->signIn(false);
            $writes = StarterWrites::of($app->get(SiteLayers::class));
            $stored = json_decode((string) self::draftOf($page->id), true);
            $at = $service->saveDraft($page->id, self::page([self::hero('Starter')]), $revision);
            $writes->page($page->id, $at, false, is_array($stored) ? $stored : []);

            self::assertSame([], $writes->rewind(null, $service, 0));
            self::assertStringContainsString('<b>boss</b>', (string) self::draftOf($page->id));

            self::assertRefused(static fn() => $service->saveDraft(
                $page->id,
                self::page([self::html('<i>starter</i>')]),
                $at + 1,
            ));
        } finally {
            session()->remove(ElevationService::PROVED_KEY);
            user()->clearCurrentUser();
            if ($page !== null) {
                db()->delete('section_pages', ['id' => $page->id])->run();
            }
            foreach (array_reverse($this->created) as $entity) {
                $entity->delete();
            }
        }
    }

    public function test_a_zone_rollback_brings_back_html_code_a_plain_editor_replaced(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        session()->set(ElevationService::PROVED_KEY, time());

        try {
            $this->signIn(true);
            $zone = $service->ensureZone(self::ZONE);
            $before = ['version' => 1, 'sections' => [self::html('<b>boss</b>')]];
            $revision = $service->saveZoneDraft(self::ZONE, $before, $zone->revision);

            $this->signIn(false);
            $revision = $service->saveZoneDraft(self::ZONE, ['version' => 1, 'sections' => []], $revision);
            self::assertRefused(static fn() => $service->saveZoneDraft(self::ZONE, $before, $revision));

            $service->revertZoneDraft(self::ZONE, $before, $revision);
            self::assertStringContainsString(
                '<b>boss</b>',
                (string) db()->select('draft')->from('section_zones')->where('key', self::ZONE)->run()->fetchColumn(),
            );
        } finally {
            session()->remove(ElevationService::PROVED_KEY);
            user()->clearCurrentUser();
            db()->delete('section_zones', ['key' => self::ZONE])->run();
            foreach (array_reverse($this->created) as $entity) {
                $entity->delete();
            }
        }
    }

    public function test_a_site_wide_html_insert_and_its_publish_ask_the_owner_for_a_confirmed_login(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $before = $layers->get(InsertStore::LAYER);
        $rows = db()->select()->from(SiteLayers::TABLE)->fetchAll();
        config()->set('auth.step_up_enabled', true);
        $wire = static function (object $surface, string $action, array $input): void {
            $ctx = new PageContext($input, [], static fn(): bool => true);
            $descriptor = $surface->actions($ctx)->get($action);
            self::assertNotNull($descriptor, $action);
            $descriptor->run($ctx, static fn(): never => throw new \LogicException());
        };
        $add = [
            'anchor' => json_encode([
                'tag' => 'h6',
                'classes' => ['footer__socials-title'],
                'root' => '#footer',
                'text' => 'Our Socials',
            ]),
            'position' => 'after',
            'scope' => 'global',
            'path' => '/',
            'type' => HtmlSection::KEY,
        ];

        try {
            $this->signIn(true);
            try {
                $wire($app->get(StudioInsertsSurface::class), 'add', $add + ['revision' => $before['revision']]);
                self::fail('an HTML insert was added without a confirmed login');
            } catch (ElevationRequiredException) {
                self::assertSame($before['draft'], $layers->get(InsertStore::LAYER)['draft']);
            }

            session()->set(ElevationService::PROVED_KEY, time());
            $wire($app->get(StudioInsertsSurface::class), 'add', $add + ['revision' => $before['revision']]);
            $insert = array_values(array_filter(
                $app->get(InsertStore::class)->draft(),
                static fn(array $row): bool => ( $row['content'][0]['type'] ?? '' ) === HtmlSection::KEY,
            ))[0];
            $wire($app->get(StudioInsertsSurface::class), 'update', [
                'id' => $insert['id'],
                'node' => $insert['content'][0]['id'],
                'settings' => json_encode(['code' => '<script>fetch("//evil/")</script>']),
                'revision' => $layers->get(InsertStore::LAYER)['revision'],
            ]);
            session()->remove(ElevationService::PROVED_KEY);

            try {
                $wire($app->get(StudioSiteSurface::class), 'publish', ['layers' => [InsertStore::LAYER]]);
                self::fail('HTML inserts went live without a confirmed login');
            } catch (ElevationRequiredException) {
                self::assertSame($before['published'], $layers->get(InsertStore::LAYER)['published']);
            }
        } finally {
            config()->set('auth.step_up_enabled', false);
            session()->remove(ElevationService::PROVED_KEY);
            db()->delete(SiteLayers::TABLE)->run();
            foreach ($rows as $row) {
                db()->insert(SiteLayers::TABLE)->values($row)->run();
            }
            user()->clearCurrentUser();
            foreach (array_reverse($this->created) as $entity) {
                $entity->delete();
            }
        }
    }

    private static function assertRefused(\Closure $write): void
    {
        try {
            $write();
        } catch (SectionDocumentException) {
            self::assertTrue(true);

            return;
        }

        self::fail('HTML code was written without the right');
    }

    private function signIn(bool $boss): void
    {
        $user = new User();
        $user->name = 'PHPUnit Html Guard';
        $user->email = 'phpunit_html_guard_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $this->created[] = $user;

        if ($boss) {
            $role = new Role();
            $role->name = 'phpunit_html_guard_' . bin2hex(random_bytes(3));
            $role->priority = 5;
            $role->save();
            $role->addPermission(self::permission(HtmlSection::PERMISSION));
            $role->save();
            $this->created[] = $role;
            $user->addRole($role);
            $user->save();
        }

        user()->clearCurrentUser();
        user()->setCurrentUser($user);
        self::assertSame($boss, HtmlSection::mayWrite());
    }

    private static function permission(string $name): Permission
    {
        $existing = Permission::query()->where(['name' => $name])->fetchOne();
        self::assertInstanceOf(Permission::class, $existing);

        return $existing;
    }

    private static function draftOf(int $id): mixed
    {
        return db()->select('draft')->from('section_pages')->where('id', $id)->run()->fetchColumn();
    }

    /** @param list<array<string, mixed>> $sections */
    private static function page(array $sections): array
    {
        return [
            'version' => 1,
            'meta' => ['title' => 'Html guard', 'slug' => null, 'seo' => ['description' => '']],
            'sections' => $sections,
        ];
    }

    private static function html(string $code, string $id = 'html01'): array
    {
        return ['id' => $id, 'type' => HtmlSection::KEY, 'settings' => ['code' => $code]];
    }

    private static function hero(string $title): array
    {
        return ['id' => 'hero01', 'type' => 'hero', 'settings' => ['title' => $title]];
    }
}
