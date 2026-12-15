<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Ai;

use Flute\Admin\Packages\MainSettings\Services\CoreSettingsProvider;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Ai\Capabilities\Support\SettingsWrite;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsWriteUndoTest extends IntegrationTestCase
{
    public function test_a_setting_kept_outside_its_sections_file_is_reported_and_can_be_undone(): void
    {
        $config = $this->bootApp()->get(ConfigurationService::class);
        $name = $this->definition('app.name');
        $section = $name->section;
        self::assertNotSame('app', $section, 'the case needs a section whose id is not its file');

        $before = (string) config('app.name');
        $renamed = 'Renamed ' . bin2hex(random_bytes(3));

        $change = SettingsWrite::definition($name, $section, $renamed);

        self::assertNotNull($change, 'a real write was reported as nothing to do');
        self::assertTrue($change->isFile());
        self::assertStringEndsWith(DIRECTORY_SEPARATOR . 'app.php', (string) $change->recordId);
        self::assertSame($renamed, config('app.name'));

        $path = (string) $change->recordId;
        $change->before === null ? unlink($path) : file_put_contents($path, (string) $change->before['contents']);
        $config->reload();

        self::assertSame($before, config('app.name'));
    }

    private function definition(string $key): SettingDefinition
    {
        $registry = new SettingsRegistry();
        ( new CoreSettingsProvider() )->register($registry);

        foreach ($registry->sections() as $section) {
            foreach ($registry->definitionsFor($section->id) as $definition) {
                if ($definition->key === $key) {
                    return $definition;
                }
            }
        }

        self::fail("no setting {$key}");
    }
}
