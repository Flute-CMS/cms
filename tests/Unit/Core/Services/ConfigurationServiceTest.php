<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\FluteTestCase;

final class ConfigurationServiceTest extends FluteTestCase
{
    public function test_constructor_respects_explicit_config_path(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Test CMS', 'debug' => false];\n");

        $config = new ConfigurationService($dir);

        self::assertSame('Test CMS', $config->get('app.name'));
        self::assertFalse($config->get('app.debug'));
    }

    public function test_a_test_run_saves_settings_outside_the_repository_and_reads_them_back(): void
    {
        $name = 'zzprobe' . bin2hex(random_bytes(3));
        // config/ files call helpers a unit run does not load: their notices are silenced here.
        $log = ini_set('error_log', '/dev/null');
        $config = new ConfigurationService();
        $own = $config->writeDirectory();

        self::assertNotNull($own, 'a test run has no directory of its own for saved settings');
        self::assertStringStartsWith(BASE_PATH . 'storage/app/config-test', $own);

        try {
            $config->set($name . '.flag', 'on');
            $config->set('app.name', 'Saved By A Test');
            $config->save();

            self::assertFileExists($own . '/' . $name . '.php');
            self::assertFileExists($own . '/app.php');
            self::assertFileDoesNotExist(BASE_PATH . 'config/' . $name . '.php');
            self::assertStringNotContainsString(
                'Saved By A Test',
                (string) file_get_contents(BASE_PATH . 'config/app.php'),
            );
            self::assertStringNotContainsString(
                'Saved By A Test',
                (string) @file_get_contents(BASE_PATH . 'config-dev/app.php'),
            );

            $again = new ConfigurationService();
            self::assertSame('on', $again->get($name . '.flag'));
            self::assertSame('Saved By A Test', $again->get('app.name'));
        } finally {
            ini_set('error_log', (string) $log);
            @unlink($own . '/' . $name . '.php');
            @unlink($own . '/app.php');
        }
    }

    public function test_a_broken_saved_settings_file_is_skipped(): void
    {
        $name = 'zzbroken' . bin2hex(random_bytes(3));
        $log = ini_set('error_log', '/dev/null');
        $own = ( new ConfigurationService() )->writeDirectory();
        self::assertNotNull($own);
        @mkdir($own, 0o755, true);
        file_put_contents($own . '/' . $name . '.php', '<?php return [');

        try {
            $config = new ConfigurationService();
            self::assertNull($config->get($name . '.flag'));
            self::assertNotNull($config->get('app.name'));
        } finally {
            ini_set('error_log', (string) $log);
            @unlink($own . '/' . $name . '.php');
        }
    }

    public function test_missing_config_directory_loads_empty_configuration(): void
    {
        $config = new ConfigurationService($this->tempDir() . '/missing');

        self::assertSame('fallback', $config->get('app.name', 'fallback'));
        self::assertSame([], $config->toArray());
    }

    public function test_save_writes_known_config_files_atomically(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Old'];\n");
        $config = new ConfigurationService($dir);

        $config->set('app.name', 'New');
        $config->save();

        self::assertSame(['name' => 'New'], require $dir . '/app.php');
        self::assertSame('New', $config->get('app.name'));
    }

    public function test_a_config_name_that_is_not_a_file_name_is_never_written(): void
    {
        $dir = $this->tempDir();
        mkdir($dir . '/nested');
        $config = new ConfigurationService($dir);

        $config->set('nested/escaped', ['k' => 'v']);
        $config->save();

        self::assertFileDoesNotExist($dir . '/nested/escaped.php');
    }

    public function test_concurrent_saves_of_different_keys_do_not_overwrite_each_other(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Old', 'debug' => false, 'url' => 'x'];\n");

        // Two requests load the same snapshot, then each saves one key.
        $a = new ConfigurationService($dir);
        $b = new ConfigurationService($dir);

        $a->set('app.name', 'New');
        $a->save();

        $b->set('app.debug', true);
        $b->save();

        self::assertSame(['name' => 'New', 'debug' => true, 'url' => 'x'], require $dir . '/app.php');
        self::assertSame('New', $b->get('app.name'));
    }

    public function test_setting_a_whole_top_level_name_replaces_the_file(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Old', 'gone' => 1];\n");
        $config = new ConfigurationService($dir);

        $config->set('app', ['name' => 'Only']);
        $config->save();

        self::assertSame(['name' => 'Only'], require $dir . '/app.php');
    }

    public function test_whole_array_set_from_a_stale_snapshot_keeps_a_concurrently_saved_key(): void
    {
        $dir = $this->tempDir();
        file_put_contents(
            $dir . '/app.php',
            "<?php\nreturn ['name' => 'Old', 'flute_key' => '', 'nested' => ['a' => 1, 'b' => 2]];\n",
        );

        $a = new ConfigurationService($dir);
        $b = new ConfigurationService($dir);

        $b->set('app.flute_key', 'KEY');
        $b->save();

        $app = $a->get('app');
        $app['name'] = 'New';
        $app['nested']['b'] = 3;
        $a->set('app', $app);
        $a->save();

        self::assertSame(
            ['name' => 'New', 'flute_key' => 'KEY', 'nested' => ['a' => 1, 'b' => 3]],
            require $dir . '/app.php',
        );
    }

    public function test_save_one_without_changes_does_not_dump_the_stale_snapshot(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Old'];\n");
        $a = new ConfigurationService($dir);
        $b = new ConfigurationService($dir);

        $b->set('app.name', 'New');
        $b->save();

        $a->set('app.name', 'Old'); // unchanged value → nothing to write
        $a->saveOne('app');

        self::assertSame(['name' => 'New'], require $dir . '/app.php');
    }

    public function test_a_fresh_instance_reads_the_value_just_written(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Old'];\n");
        self::assertSame('Old', ( new ConfigurationService($dir) )->get('app.name'));

        // Two writes in the same second: an mtime-validated opcache would miss the second one.
        foreach (['First', 'Second'] as $name) {
            $writer = new ConfigurationService($dir);
            $writer->set('app.name', $name);
            $writer->save();

            self::assertSame($name, ( new ConfigurationService($dir) )->get('app.name'));
        }
    }

    public function test_a_module_config_stores_only_the_changed_keys_and_keeps_its_defaults(): void
    {
        $dir = $this->tempDir();
        $module = $this->tempDir() . '/shop.php';
        file_put_contents(
            $module,
            "<?php\nreturn ['public' => ['list' => true, 'prices' => true], 'groups' => [1, 2], 'name' => 'Shop'];\n",
        );

        $config = new ConfigurationService($dir);
        $config->loadCustomConfig($module, 'shop');
        $config->set('shop.public.list', false);
        $config->set('shop.groups', []);
        $config->set('shop.name', 'Shop'); // unchanged → not stored
        $config->save();

        self::assertSame(['public' => ['list' => false], 'groups' => []], require $dir . '/shop.php');
        self::assertFalse($config->get('shop.public.list'), 'the saving request lost the value');
        self::assertTrue($config->get('shop.public.prices'), 'the saving request lost the module defaults');

        // The module ships a new default later: it reaches the site, the stored choice stays.
        file_put_contents(
            $module,
            "<?php\nreturn ['public' => ['list' => true, 'prices' => false], 'groups' => [1, 2], 'name' => 'Store'];\n",
        );
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($module, true);
        }
        $next = new ConfigurationService($dir);
        $next->loadCustomConfig($module, 'shop');

        self::assertFalse($next->get('shop.public.list'));
        self::assertFalse($next->get('shop.public.prices'));
        self::assertSame([], $next->get('shop.groups'));
        self::assertSame('Store', $next->get('shop.name'));

        $next->set('shop.public.prices', true);
        $next->save();
        self::assertSame(['public' => ['list' => false, 'prices' => true], 'groups' => []], require $dir . '/shop.php');
    }

    public function test_a_module_config_set_as_a_whole_stores_only_what_differs_from_its_defaults(): void
    {
        $dir = $this->tempDir();
        $module = $this->tempDir() . '/shop.php';
        file_put_contents(
            $module,
            "<?php\nreturn ['public' => ['list' => true, 'prices' => true], 'rates' => ['a.b' => 1], 'name' => 'Shop'];\n",
        );

        $config = new ConfigurationService($dir);
        $config->loadCustomConfig($module, 'shop');
        $config->set('shop', [
            'public' => ['list' => false, 'prices' => true],
            'rates' => ['a.b' => 1],
            'name' => 'Shop',
        ]);
        $config->save();
        self::assertSame(['public' => ['list' => false]], require $dir . '/shop.php');

        $again = new ConfigurationService($dir);
        $again->loadCustomConfig($module, 'shop');
        $again->set('shop', ['a.b' => 2] + $again->get('shop'));
        $again->save();
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($dir . '/shop.php', true);
        }
        self::assertEquals(['public' => ['list' => false], 'a.b' => 2], require $dir . '/shop.php');
    }

    public function test_an_emptied_map_of_a_module_config_stays_empty(): void
    {
        $dir = $this->tempDir();
        $module = $this->tempDir() . '/shop.php';
        file_put_contents($module, "<?php\nreturn ['limits' => ['day' => 5, 'week' => 20], 'name' => 'Shop'];\n");

        $config = new ConfigurationService($dir);
        $config->loadCustomConfig($module, 'shop');
        $config->set('shop.limits', []);
        $config->save();

        self::assertSame(['limits' => []], require $dir . '/shop.php');
        self::assertSame([], $config->get('shop.limits'), 'the saving request got the defaults back');

        $next = new ConfigurationService($dir);
        $next->loadCustomConfig($module, 'shop');
        self::assertSame([], $next->get('shop.limits'), 'the defaults came back on the next request');
        self::assertSame('Shop', $next->get('shop.name'));
    }

    public function test_a_map_of_a_module_config_that_lost_a_key_does_not_get_it_back(): void
    {
        $dir = $this->tempDir();
        $module = $this->tempDir() . '/bonus.php';
        file_put_contents(
            $module,
            "<?php\nreturn ['days' => [1 => 'coin', 2 => 'coin', 3 => 'case'], 'look' => ['tone' => 'warm', 'size' => 'lg'], 'name' => 'Bonus'];\n",
        );

        $config = new ConfigurationService($dir);
        $config->loadCustomConfig($module, 'bonus');
        $config->set('bonus.days', [1 => 'coin', 2 => 'gem']);
        $config->set('bonus.look.tone', 'cold');
        $config->save();

        self::assertSame([1 => 'coin', 2 => 'gem'], $config->get('bonus.days'), 'the saving request got the day back');

        $next = new ConfigurationService($dir);
        $next->loadCustomConfig($module, 'bonus');
        self::assertSame(
            [1 => 'coin', 2 => 'gem'],
            $next->get('bonus.days'),
            'the removed day came back on the next request',
        );
        self::assertSame(
            ['tone' => 'cold', 'size' => 'lg'],
            $next->get('bonus.look'),
            'a map that lost nothing still merges',
        );

        // Another save keeps the map short, and a key put back makes it an ordinary override again.
        $next->set('bonus.name', 'Daily');
        $next->save();
        $third = new ConfigurationService($dir);
        $third->loadCustomConfig($module, 'bonus');
        self::assertSame([1 => 'coin', 2 => 'gem'], $third->get('bonus.days'));

        $third->set('bonus.days', [1 => 'coin', 2 => 'gem', 3 => 'case']);
        $third->save();
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($dir . '/bonus.php', true);
        }
        self::assertSame(
            ['days' => [2 => 'gem'], 'look' => ['tone' => 'cold'], 'name' => 'Daily'],
            require $dir . '/bonus.php',
        );
    }

    public function test_broken_config_file_does_not_prevent_valid_configs_from_loading(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/app.php', "<?php\nreturn ['name' => 'Safe'];\n");
        file_put_contents($dir . '/broken.php', "<?php\nthrow new RuntimeException('boom');\n");
        file_put_contents($dir . '/invalid.php', "<?php\nreturn 'not-array';\n");

        $config = new ConfigurationService($dir);

        self::assertSame('Safe', $config->get('app.name'));
        self::assertSame('fallback', $config->get('broken.name', 'fallback'));
        self::assertSame('fallback', $config->get('invalid.name', 'fallback'));
    }

    private function tempDir(): string
    {
        $dir = str_replace(
            '\\',
            '/',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-config-' . bin2hex(random_bytes(6)),
        );
        mkdir($dir, 0o777, true);

        return $dir;
    }
}
