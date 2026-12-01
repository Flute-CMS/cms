<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Events\SettingsSavedEvent;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Whoever saves settings, a listener learns which section and keys changed; the test leaves the repository's config/ alone.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsSavedEventTest extends IntegrationTestCase
{
    public function test_a_save_announces_the_section_and_the_changed_keys(): void
    {
        $config = $this->bootApp()->get(ConfigurationService::class);

        $heard = [];
        events()->addListener(SettingsSavedEvent::NAME, static function (SettingsSavedEvent $event) use (
            &$heard,
        ): void {
            $heard[$event->section] = $event->keys;
        });

        $before = (string) file_get_contents(BASE_PATH . 'config/app.php');
        $config->set('app.name', 'Announced');
        $config->set('app.name', 'Announced Twice');
        $config->save();

        self::assertSame(['app' => ['app.name']], $heard);
        self::assertSame('Announced Twice', \config('app.name'));
        self::assertSame($before, (string) file_get_contents(BASE_PATH . 'config/app.php'));
        self::assertFileExists((string) $config->writeDirectory() . '/app.php');

        $heard = [];
        $config->save();
        self::assertSame([], $heard, 'a save with nothing changed announced itself');
    }
}
