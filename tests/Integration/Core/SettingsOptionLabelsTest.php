<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A settings select whose option names are translation keys shows the translated names. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsOptionLabelsTest extends IntegrationTestCase
{
    public function test_option_keys_are_translated_and_plain_names_kept(): void
    {
        $this->bootApp('/');
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('zzopts')->label('def.more_options'));
        $registry->add(
            SettingDefinition::make('zzopts.mode')
                ->section('zzopts')
                ->control('select')
                ->options(['a' => 'def.more_options', 'b' => 'Public #1 · Mirage'])
                ->default('a'),
        );

        $field = self::find(( new SettingsFormBuilder() )->build($registry, 'zzopts', '/save'), 'mode');

        self::assertNotNull($field);
        self::assertSame(['a' => __('def.more_options'), 'b' => 'Public #1 · Mirage'], $field->getProp('options'));
        self::assertNotSame('def.more_options', __('def.more_options'));
    }

    private static function find(Component $component, string $name): ?Component
    {
        if ($component->getProp('name') === $name) {
            return $component;
        }
        foreach ($component->getChildren() as $child) {
            $found = $child instanceof Component ? self::find($child, $name) : null;
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
