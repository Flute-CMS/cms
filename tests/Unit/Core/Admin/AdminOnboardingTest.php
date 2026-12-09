<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\UI\Onboarding\Announcement;
use Flute\Admin\UI\Onboarding\AnnouncementRegistry;
use Flute\Admin\UI\Onboarding\CoreAnnouncements;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Onboarding\ShellOnboarding;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;

final class AdminOnboardingTest extends FluteTestCase
{
    private static function slide(): array
    {
        return [['title' => 't', 'text' => 'x']];
    }

    public function test_routes_match_exact_path_and_children_only(): void
    {
        $a = new Announcement('a', self::slide(), routes: ['/admin/ai']);

        self::assertTrue($a->matches('/admin/ai', '2.0.0'));
        self::assertTrue($a->matches('admin/ai/42/', '2.0.0'));
        self::assertFalse($a->matches('/admin/aim', '2.0.0'));
        self::assertFalse($a->matches('/admin', '2.0.0'));
        self::assertTrue(( new Announcement('b', self::slide()) )->matches('/admin/anything', '2.0.0'));
    }

    public function test_since_waits_for_the_engine_version(): void
    {
        $a = new Announcement('a', self::slide(), since: '2.1.0');

        self::assertFalse($a->matches('/admin', '2.0.9'));
        self::assertTrue($a->matches('/admin', '2.1.0'));
        self::assertTrue($a->matches('/admin', '2.2.0'));
    }

    public function test_next_picks_by_order_and_skips_seen_and_forbidden(): void
    {
        $registry = (new AnnouncementRegistry())
            ->register(new Announcement('late', self::slide(), order: 50))
            ->register(new Announcement('boss', self::slide(), permission: 'admin.boss', order: 5))
            ->register(new Announcement('first', self::slide(), order: 10));
        $admin = static fn(string $cap): bool => $cap === 'admin';

        self::assertSame('first', $registry->next('/admin', $admin, [])?->id);
        self::assertSame('late', $registry->next('/admin', $admin, ['first' => 1])?->id);
        self::assertNull($registry->next('/admin', $admin, ['first' => 1, 'late' => 1]));
        self::assertSame('boss', $registry->next('/admin', static fn(): bool => true, [])?->id);
    }

    public function test_a_throwing_permission_probe_hides_the_item(): void
    {
        $registry = ( new AnnouncementRegistry() )->register(new Announcement('a', self::slide()));

        self::assertNull($registry->next('/admin', static fn(): bool => throw new \RuntimeException('x'), []));
    }

    public function test_only_the_newest_reached_release_opens_by_itself(): void
    {
        $registry = (new AnnouncementRegistry())
            ->register(new Announcement('r1', self::slide(), since: '1.9.0', order: 20))
            ->register(new Announcement('r2', self::slide(), since: '2.0.0', order: 20))
            ->register(new Announcement('r3', self::slide(), since: '2.1.0', order: 20));
        $can = static fn(): bool => true;

        self::assertSame(
            ['r2', 'r1'],
            array_map(static fn(Announcement $a): string => $a->id, $registry->releases('2.0.0')),
        );
        self::assertSame('r2', $registry->next('/admin', $can, [], '2.0.0')?->id);
        // Seen the current one: older release notes never pop up as a backlog.
        self::assertNull($registry->next('/admin', $can, ['r2' => 1], '2.0.0'));
        self::assertSame('r3', $registry->next('/admin', $can, ['r2' => 1], '2.1.0')?->id);
    }

    public function test_core_announcements_are_registered_with_existing_translations(): void
    {
        $registry = AnnouncementRegistry::withCore();
        self::assertFalse($registry->has('core.page.ai'), 'the assistant page intro comes with the AI module');
        $registry->register(CoreAnnouncements::assistantPage());

        foreach (['core.welcome', 'core.whats-new.2.0.0', 'core.page.ai'] as $id) {
            self::assertTrue($registry->has($id), $id);
        }
        self::assertSame(Announcement::LAYOUT_SPLIT, $registry->get('core.welcome')?->layout);

        $catalogues = [];
        foreach (['ru', 'en'] as $lang) {
            $catalogues[$lang] = require self::projectPath("i18n/{$lang}/admin-onboarding.php");
        }

        foreach ($registry->all() as $item) {
            $keys = [$item->primary['label'] ?? null, $item->secondary['label'] ?? null];
            foreach ($item->slides as $slide) {
                $keys[] = $slide['title'];
                $keys[] = $slide['text'];
                foreach ($slide['features'] ?? [] as $feature) {
                    $keys[] = $feature['title'];
                    $keys[] = $feature['text'];
                }
                foreach ($slide['scenes'] ?? [] as $scene) {
                    $keys[] = $scene['title'];
                    $keys[] = $scene['text'];
                    self::assertFileExists(self::projectPath(
                        'app/Core/Modules/Admin/UI/Resources/views/'
                        . strtr(substr($scene['view'], 10), '.', '/')
                        . '.blade.php',
                    ));
                }
                if ($item->layout === Announcement::LAYOUT_SCENES) {
                    continue;
                }
                self::assertFileExists(self::projectPath('public/' . $slide['image'] . '.webp'));
                self::assertFileExists(self::projectPath('public/' . $slide['image'] . '.avif'));
            }

            foreach (array_filter($keys) as $key) {
                foreach ($catalogues as $lang => $catalogue) {
                    $path = explode('.', substr($key, strlen('admin-onboarding.')));
                    $value = $catalogue;
                    foreach ($path as $part) {
                        $value = is_array($value) ? $value[$part] ?? null : null;
                    }
                    self::assertIsString($value, "{$lang}: {$key}");
                }
            }
        }
    }

    public function test_module_can_register_into_the_core_registry(): void
    {
        $registry = new AnnouncementRegistry();
        CoreAnnouncements::register($registry);
        $registry->register(new Announcement('shop.welcome', self::slide(), routes: ['/admin/shop'], order: 30));

        self::assertSame(
            'shop.welcome',
            $registry->next(
                '/admin/shop',
                static fn(): bool => true,
                [
                    'core.welcome' => 1,
                    'core.whats-new.2.0.0' => 1,
                ],
                '2.0.0',
            )?->id,
        );
    }

    public function test_seen_state_keeps_first_time_and_ignores_junk(): void
    {
        $user = new User();
        $user->onboarding = ['a' => 5, 7 => 1, 'b' => 'x', 'c' => 9];

        self::assertSame(['a' => 5, 'c' => 9], OnboardingState::seen($user));
        self::assertTrue(OnboardingState::has($user, 'c'));
        self::assertFalse(OnboardingState::has(null, 'c'));
        self::assertSame(['a' => 5, 'n' => 100], OnboardingState::with(['a' => 5], 'n', 100));
        self::assertSame(['a' => 5], OnboardingState::with(['a' => 5], 'a', 100));
    }

    public function test_only_known_keys_may_be_marked(): void
    {
        $registry = ( new AnnouncementRegistry() )->register(new Announcement('core.welcome', self::slide()));

        self::assertTrue(OnboardingState::isKnown('core.welcome', $registry));
        self::assertTrue(OnboardingState::isKnown(OnboardingState::TUTORIALS, $registry));
        self::assertTrue(OnboardingState::isKnown('update.2.1.0', $registry));
        self::assertFalse(OnboardingState::isKnown('update.', $registry));
        self::assertFalse(OnboardingState::isKnown('update.../x', $registry));
        self::assertFalse(OnboardingState::isKnown('anything', $registry));
        self::assertNull(OnboardingState::updateKey(str_repeat('9', 40)));
        self::assertTrue(OnboardingState::isKnown('hint.server-panel', $registry));
        self::assertFalse(OnboardingState::isKnown('hint.', $registry));
        self::assertFalse(OnboardingState::isKnown('hint.Server Panel', $registry));
        self::assertNull(OnboardingState::hintKey(str_repeat('a', 49)));
        self::assertSame('setup.skip.example.plugin', OnboardingState::skipKey('example.plugin'));
        self::assertNull(OnboardingState::skipKey('../x'));
        self::assertNull(OnboardingState::skipKey(''));
    }

    public function test_setup_progress_counts_done_and_picks_the_first_open_step(): void
    {
        $progress = ShellOnboarding::progress([
            ['key' => 'a', 'done' => true],
            ['key' => 'b', 'done' => false],
            ['key' => 'c', 'done' => false],
        ]);

        self::assertSame(1, $progress['done']);
        self::assertSame(3, $progress['total']);
        self::assertSame(33, $progress['percent']);
        self::assertSame('b', $progress['next']['key'] ?? null);

        $complete = ShellOnboarding::progress([['key' => 'a', 'done' => true]]);
        self::assertSame(100, $complete['percent']);
        self::assertNull($complete['next']);
    }

    public function test_docs_links_follow_the_language(): void
    {
        self::assertSame('https://docs.flute-cms.com/ru/users/roles', Docs::url('users/roles', 'ru'));
        self::assertSame('https://docs.flute-cms.com/en/start/first-steps', Docs::url(lang: 'de'));
        self::assertSame('https://docs.flute-cms.com/en', Docs::url('', 'en'));
    }
}
