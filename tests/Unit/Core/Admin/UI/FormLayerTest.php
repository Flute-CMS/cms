<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Form\Field;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Form\FormSnapshot;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

/** Test-local model with a unique name to avoid cross-file redeclare. */
final class FormFakeModel
{
    public function __construct(
        public string $name = 'Bob',
        public string $email = 'bob@example.com',
    ) {
    }
}

final class FormFakeArrayModel
{
    public function toArray(): array
    {
        return ['name' => 'Alice', 'email' => 'alice@example.com'];
    }
}

final class FormLayerTest extends FluteTestCase
{
    public function test_form_type_and_defaults(): void
    {
        $form = Form::make('user-form');

        self::assertSame('form', $form->getType());
        self::assertSame('user-form', $form->getId());
        self::assertSame('post', $form->getProp('method'));
        self::assertTrue((bool) $form->getProp('dirtyGuard'));
    }

    public function test_a_date_input_is_the_kit_picker_and_posts_what_the_native_one_would(): void
    {
        $at = Input::make('starts_at')->type('datetime-local');

        self::assertSame('field-date', $at->getType());
        self::assertTrue($at->getProp('withTime'));
        self::assertSame(['dateFormat' => 'Y-m-d\\TH:i'], $at->getProp('config'));
        self::assertTrue(Input::make('at')->type('time')->getProp('timeOnly'));
        self::assertSame('field-input', Input::make('mail')->type('email')->getType());
    }

    public function test_bind_array_and_values_keyed_by_field_name(): void
    {
        $form = Form::make('f')
            ->bind(['name' => 'Bob', 'email' => 'bob@x.io'])
            ->fields([
                Input::make('name'),
                Input::make('email')->type('email'),
            ]);

        self::assertSame(['name' => 'Bob', 'email' => 'bob@x.io'], $form->values());
    }

    public function test_bind_object_extracts_values(): void
    {
        $form = Form::make('f')
            ->bind(new FormFakeModel())
            ->fields([Input::make('name'), Input::make('email')]);

        self::assertSame('Bob', $form->values()['name']);
        self::assertSame('bob@example.com', $form->values()['email']);
    }

    public function test_bind_object_with_to_array(): void
    {
        $form = Form::make('f')
            ->bind(new FormFakeArrayModel())
            ->fields([Input::make('name')]);

        self::assertSame('Alice', $form->values()['name']);
    }

    public function test_values_fall_back_to_field_default_and_value(): void
    {
        $form = Form::make('f')->fields([
            Input::make('role')->default('user'),
            Input::make('status')->value('active'),
        ]);

        self::assertSame(['role' => 'user', 'status' => 'active'], $form->values());
    }

    public function test_snapshot_is_key_order_independent(): void
    {
        $a = Form::make('a')
            ->bind(['name' => 'Bob', 'email' => 'b@x.io'])
            ->fields([Input::make('name'), Input::make('email')]);

        $b = Form::make('b')
            ->bind(['email' => 'b@x.io', 'name' => 'Bob'])
            ->fields([Input::make('email'), Input::make('name')]);

        self::assertSame($a->snapshot(), $b->snapshot());
        self::assertSame(FormSnapshot::from($a->values())->hash(), $a->snapshot());
    }

    public function test_validate_required(): void
    {
        $form = Form::make('f')
            ->fields([Input::make('name', 'Name')])
            ->rules(['name' => 'required']);

        $errors = $form->validate(['name' => '']);

        self::assertArrayHasKey('name', $errors);
        self::assertStringContainsString('Name', $errors['name']);
        self::assertStringContainsString('required', $errors['name']);
    }

    public function test_validate_email(): void
    {
        $form = Form::make('f')
            ->fields([Input::make('email', 'Email')])
            ->rules(['email' => 'email']);

        self::assertArrayHasKey('email', $form->validate(['email' => 'not-an-email']));
        self::assertSame([], $form->validate(['email' => 'ok@example.com']));
    }

    public function test_validate_max(): void
    {
        $form = Form::make('f')
            ->fields([Input::make('name', 'Name')])
            ->rules(['name' => 'max:3']);

        self::assertArrayHasKey('name', $form->validate(['name' => 'toolong']));
        self::assertSame([], $form->validate(['name' => 'abc']));
    }

    public function test_validate_min(): void
    {
        $form = Form::make('f')->rules(['pin' => 'min:4']);

        self::assertArrayHasKey('pin', $form->validate(['pin' => '12']));
        self::assertSame([], $form->validate(['pin' => '1234']));
    }

    public function test_validate_combines_rules_first_failure_wins(): void
    {
        $form = Form::make('f')->rules(['email' => ['required', 'email', 'max:5']]);

        $errors = $form->validate(['email' => '']);
        self::assertSame(['email'], array_keys($errors));
        self::assertStringContainsString('required', $errors['email']);
    }

    public function test_only_dirty_reduces_payload(): void
    {
        $form = Form::make('f');
        $reduced = $form->onlyDirty(['name' => 'Alice', 'email' => 'a@x.io', 'role' => 'admin'], ['name', 'role']);

        self::assertSame(['name' => 'Alice', 'role' => 'admin'], $reduced);
    }

    public function test_action_sanitizes_safe_url(): void
    {
        $form = Form::make('f')->action('/admin/users/1');

        self::assertSame('/admin/users/1', $form->getProp('action'));
    }

    public function test_action_rejects_javascript_scheme(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Form::make('f')->action('javascript:alert(1)');
    }

    public function test_method_lowercased(): void
    {
        $form = Form::make('f')->method('PUT');

        self::assertSame('put', $form->getProp('method'));
    }

    public function test_field_fluent_props_land_in_to_array(): void
    {
        $field = Input::make('email', 'Email Address')
            ->type('email')
            ->required()
            ->help('We never share it')
            ->placeholder('you@example.com')
            ->default('hi@x.io');

        $array = $field->toArray();

        self::assertSame('field-input', $array['type']);
        self::assertSame('email', $array['id']);
        self::assertSame('email', $array['props']['name']);
        self::assertSame('Email Address', $array['props']['label']);
        self::assertSame('email', $array['props']['type']);
        self::assertTrue($array['props']['required']);
        self::assertSame('We never share it', $array['props']['help']);
        self::assertSame('you@example.com', $array['props']['placeholder']);
        self::assertSame('hi@x.io', $array['props']['default']);
    }

    public function test_field_name_stored_as_id_and_prop(): void
    {
        $field = Textarea::make('bio');

        self::assertSame('bio', $field->getId());
        self::assertSame('bio', $field->getProp('name'));
        self::assertSame('bio', $field->name());
    }

    public function test_select_options_prop(): void
    {
        $field = Select::make('role')->options(['admin' => 'Admin', 'user' => 'User']);

        self::assertSame(['admin' => 'Admin', 'user' => 'User'], $field->getProp('options'));
        self::assertSame('field-select', $field->getType());
    }

    public function test_field_types(): void
    {
        self::assertSame('field-switch', SwitchField::make('active')->getType());
        self::assertSame('field-hidden', Hidden::make('token')->getType());
        self::assertInstanceOf(Field::class, Input::make('x'));
    }
}
