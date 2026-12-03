<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Services {
    use Flute\Tests\Unit\CoreModules\Profile\ProfileTestRuntime;

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return ProfileTestRuntime::config($key, $default);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\cache')) {
        function cache(?string $key = null): mixed
        {
            $cache = ProfileTestRuntime::cache();

            return $key === null ? $cache : $cache->get($key);
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Profile {
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Modules\Profile\Services\ProfileEditTabService;
    use Flute\Core\Modules\Profile\Services\ProfileTabService;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;

    final class ProfileTabServicesTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            ProfileTestRuntime::reset();
        }

        public function test_profile_tabs_deduplicate_by_path_using_lowest_order_as_highest_priority(): void
        {
            $service = new ProfileTabService();
            $service->registerTab(new TestProfileTab('slow', 'activity', 'Low priority', 200));
            $service->registerTab(new TestProfileTab('fast', 'activity', 'High priority', 10, icon: 'high-icon'));
            $service->registerTab(new TestProfileTab('wall', 'wall', 'Wall', 50));

            $tabs = $service->getTabs()->all();

            self::assertSame('activity', $tabs[0]['path']);
            self::assertSame('High priority', $tabs[0]['title']);
            self::assertSame('high-icon', $tabs[0]['icon']);
            self::assertSame('wall', $tabs[1]['path']);
            self::assertSame(['fast', 'slow'], $service->getTabsByPath('activity')->map->getId()->values()->all());
        }

        public function test_edit_tabs_apply_same_deduplication_and_priority_rules(): void
        {
            $service = new ProfileEditTabService();
            $service->register(new TestProfileTab('default', 'settings', 'Default settings', 100));
            $service->register(new TestProfileTab('override', 'settings', 'Override settings', 5, fullWidth: true));

            $tabs = $service->getTabs()->all();

            self::assertCount(1, $tabs);
            self::assertSame('settings', $tabs[0]['path']);
            self::assertSame('Override settings', $tabs[0]['title']);
            self::assertTrue($tabs[0]['isFullWidth']);
        }

        public function test_hidden_tabs_are_filtered_from_navigation_and_rendering(): void
        {
            $service = new ProfileTabService();
            $service->registerTab(
                new TestProfileTab('private', 'activity', 'Private', 1, content: 'private', canView: false),
            );
            $service->registerTab(new TestProfileTab('public', 'activity', 'Public', 10, content: 'public'));
            $service->registerTab(new TestProfileTab('wall', 'wall', 'Wall', 20, content: 'wall'));

            $user = $this->user();

            $tabs = $service->getTabs($user)->all();

            self::assertSame('Public', $tabs[0]['title']);
            self::assertSame('public', $service->renderTabsByPath('activity', $user));
        }

        public function test_malformed_custom_order_is_ignored_without_injecting_unknown_paths(): void
        {
            ProfileTestRuntime::$config['profile.tabs_order'] = [
                'social',
                ['not-a-path'],
                ' ',
                '../admin',
                'main',
                'missing',
            ];

            $service = new ProfileTabService();
            $service->registerTab(new TestProfileTab('wall', 'wall', 'Wall', 30));
            $service->registerTab(new TestProfileTab('main', 'main', 'Main', 10));
            $service->registerTab(new TestProfileTab('social', 'social', 'Social', 20));

            self::assertSame(['social', 'main', 'wall'], array_column($service->getTabs()->all(), 'path'));

            ProfileTestRuntime::$config['profile.tabs_order'] = 'not-an-array';

            self::assertSame(['main', 'social', 'wall'], array_column($service->getTabs()->all(), 'path'));
        }

        public function test_unique_tab_paths_filter_malformed_cache_entries_before_sorting(): void
        {
            ProfileTestRuntime::$config['profile.tabs_order'] = ['wall', '../bad', 'social'];
            ProfileTestRuntime::cache()->set('profile_tabs_cache', [
                ['id' => 'social', 'path' => 'social', 'title' => 'Social', 'icon' => null],
                ['id' => 'bad', 'path' => '../bad', 'title' => 'Bad', 'icon' => null],
                'not-an-array',
                ['id' => 'wall', 'path' => 'wall', 'title' => 'Wall', 'icon' => null],
            ]);

            $paths = (new ProfileTabService())
                ->getUniqueTabPaths()
                ->pluck('path')
                ->all();

            self::assertSame(['wall', 'social'], $paths);
        }

        public function test_cache_tabs_for_admin_uses_same_duplicate_priority_rule(): void
        {
            $service = new ProfileTabService();
            $service->registerTab(new TestProfileTab('default', 'activity', 'Default', 100));
            $service->registerTab(new TestProfileTab('override', 'activity', 'Override', 1));

            $service->cacheTabsForAdmin();

            self::assertSame(
                [
                    [
                        'id' => 'activity',
                        'path' => 'activity',
                        'title' => 'Override',
                        'icon' => null,
                    ],
                ],
                $service->getCachedTabs(),
            );
        }

        #[DataProvider('invalidTabs')]
        public function test_register_rejects_invalid_tab_metadata(string $id, string $path, int $order): void
        {
            $this->expectException(\InvalidArgumentException::class);

            ( new ProfileTabService() )->registerTab(new TestProfileTab($id, $path, 'Broken', $order));
        }

        public function test_invalid_requested_paths_return_empty_collections(): void
        {
            $service = new ProfileTabService();
            $service->registerTab(new TestProfileTab('wall', 'wall', 'Wall', 10));

            self::assertTrue($service->getTabsByPath('../admin')->isEmpty());
            self::assertTrue($service->getTabsByPath('/wall')->isEmpty());
        }

        public static function invalidTabs(): array
        {
            return [
                'blank id' => ['', 'wall', 10],
                'blank path' => ['wall', ' ', 10],
                'slash path' => ['wall', '/wall', 10],
                'path traversal' => ['wall', '../admin', 10],
                'query path' => ['wall', 'wall?admin=1', 10],
                'negative order' => ['wall', 'wall', -1],
            ];
        }

        private function user(): User
        {
            $user = new User();
            $user->id = 1;
            $user->name = 'Tester';

            return $user;
        }
    }
}
