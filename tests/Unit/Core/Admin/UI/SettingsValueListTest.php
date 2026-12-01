<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\UI\Form\Fields\ValueList;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Tests\Support\FluteTestCase;

final class SettingsValueListTest extends FluteTestCase
{
    private const PROPS = ['type' => 'number', 'min' => 1, 'max' => 365, 'maxItems' => 4];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Support/translator_stub.php';
    }

    public function test_typed_text_and_a_list_read_into_the_values_in_the_order_typed(): void
    {
        self::assertSame([[45, 2, 120], null], ValueList::parse(' 45, 2;;120, 45 ', self::PROPS));
        self::assertSame([[7, 30], null], ValueList::parse(['7', '', 30], self::PROPS));
        self::assertSame([[], null], ValueList::parse('', self::PROPS));
        self::assertSame([['gold', 'vip'], null], ValueList::parse("gold\nvip, gold", []));
    }

    public function test_a_value_that_breaks_the_props_refuses_the_whole_list(): void
    {
        foreach (['2, many', '0', '400', '1, 2, 3, 4, 5'] as $posted) {
            [$values, $why] = ValueList::parse($posted, self::PROPS);
            self::assertSame([], $values, $posted);
            self::assertNotNull($why, $posted);
        }
    }

    public function test_the_save_refuses_beside_the_field_and_stores_a_list(): void
    {
        $definitions = [self::list('mymod.terms')];

        [$posted, $refused] = SaveSectionAction::typedNumbers($definitions, ['terms' => '2, 45, 120']);
        self::assertSame([], $refused);
        self::assertSame([2, 45, 120], $posted['terms']);
        self::assertSame([2, 45, 120], ( new SettingsPersister() )->resolveValue($definitions[0], $posted));

        // One number alone is still a list, not a number.
        self::assertSame([['terms' => [30]], []], SaveSectionAction::typedNumbers($definitions, ['terms' => '30']));

        [, $refused] = SaveSectionAction::typedNumbers($definitions, ['terms' => '2, 999']);
        self::assertSame(['terms'], array_keys($refused));
    }

    public function test_the_form_draws_the_list_with_its_props_and_stored_values(): void
    {
        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('mymod')->label('l.section'));
        $registry->add(self::list('mymod.terms')->value([7, 30]));

        $field = self::find(( new SettingsFormBuilder() )->build($registry, 'mymod', '/save'), 'terms');

        self::assertInstanceOf(ValueList::class, $field);
        self::assertSame(['7, 30', 365, 4], [
            $field->getProp('value'),
            $field->getProp('max'),
            $field->getProp('maxItems'),
        ]);
    }

    private static function list(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)->section('mymod')->control('list')->props(self::PROPS);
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
