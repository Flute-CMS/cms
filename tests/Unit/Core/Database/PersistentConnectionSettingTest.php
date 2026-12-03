<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Flute\Core\Database\DatabaseManager;
use Flute\Tests\Support\FluteTestCase;

/** `app.db_persistent` decides `PDO::ATTR_PERSISTENT` of the primary connection, whatever the database config says. */
final class PersistentConnectionSettingTest extends FluteTestCase
{
    public function test_the_setting_wins_over_the_connection_options_both_ways(): void
    {
        self::assertTrue(self::applied(true, false));
        self::assertTrue(self::applied(true, null));
        self::assertFalse(self::applied(false, true));
        self::assertFalse(self::applied(false, null));
    }

    private static function applied(bool $setting, ?bool $inConfig): bool
    {
        $options = $inConfig === null ? [] : [\PDO::ATTR_PERSISTENT => $inConfig];
        $config = [
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'mysql']],
            'connections' => ['mysql' => ['options' => $options]],
        ];

        $manager = ( new \ReflectionClass(DatabaseManager::class) )->newInstanceWithoutConstructor();
        $apply = new \ReflectionMethod(DatabaseManager::class, 'applyPersistence');
        $apply->invokeArgs($manager, [&$config, $setting]);

        return ( $config['connections']['mysql']['options'][\PDO::ATTR_PERSISTENT] ?? false ) === true;
    }
}
