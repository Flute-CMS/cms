<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Tests\Support\FluteTestCase;

final class SettingsNumberBoundsTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Support/translator_stub.php';
    }

    public function test_a_number_outside_the_bounds_of_its_field_is_refused_beside_it(): void
    {
        $definitions = [
            self::number('mymod.attempts')->props(['min' => 1, 'max' => 20]),
            self::number('mymod.rate')->props(['min' => 0]),
            self::number('mymod.free'),
        ];
        $save = static fn(array $posted): array => SaveSectionAction::typedNumbers($definitions, $posted);

        [$posted, $refused] = $save(['attempts' => '999', 'rate' => '-3', 'free' => '-7']);
        self::assertSame(['attempts', 'rate'], array_keys($refused));
        self::assertSame(-7, $posted['free']);
        self::assertSame(['attempts'], array_keys($save(['attempts' => ' 0 ', 'rate' => '2.5'])[1]));
        self::assertSame([['attempts' => 20, 'rate' => 0], []], $save(['attempts' => '20', 'rate' => '0']));
    }

    public function test_text_in_a_number_field_is_refused_beside_the_field_and_an_empty_one_is_left_alone(): void
    {
        $definitions = [self::number('mymod.attempts')->label('l.attempts')->props(['min' => 1, 'max' => 20])];

        [$posted, $refused] = SaveSectionAction::typedNumbers($definitions, ['attempts' => 'many', 'other' => 'x']);
        self::assertSame(['attempts'], array_keys($refused));
        self::assertStringContainsString('l.attempts', $refused['attempts']);
        self::assertSame('many', $posted['attempts']);

        self::assertSame([['attempts' => ''], []], SaveSectionAction::typedNumbers($definitions, ['attempts' => '']));
    }

    public function test_the_bounds_reach_the_field_the_form_draws(): void
    {
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('mymod')->label('l.section'));
        $registry->add(self::number('mymod.attempts')->props(['min' => 1, 'max' => 20]));

        $field = self::find(( new SettingsFormBuilder() )->build($registry, 'mymod', '/save'), 'attempts');

        self::assertSame(['number', 1, 20], [$field?->getProp('type'), $field->getProp('min'), $field->getProp('max')]);
    }

    private static function number(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)->section('mymod')->control('number');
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
