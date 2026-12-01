<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form;

use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\CheckBox;
use Flute\Admin\UI\Form\Fields\Chips;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Surfaces\Values\Field;

final class ActionFields
{
    /**
     * @param list<Field> $fields
     * @param bool $checkboxes a toggle is a checkbox row (an option of an action) instead of a switch (a setting)
     * @return list<Component>
     */
    public static function map(array $fields, string $idPrefix, bool $checkboxes = false): array
    {
        $out = [];
        $pending = null;
        foreach ($fields as $field) {
            $label = (string) __($field->label);
            $options = array_map(static fn(string $option): string => (string) __($option), $field->options);

            if ($field->type === Field::DURATION) {
                // The kit's own term field: the admin form kit has none, and both hosts must post the same names.
                $control = Component::make('raw', $idPrefix . '-' . $field->name)->props([
                    'html' => (string) view('admin::ui.schema.partials.action-duration', [
                        'field' => $field,
                        'idPrefix' => $idPrefix . '-',
                    ]),
                ]);
            } else {
                $control = self::control($field, $label, $options, $checkboxes);
            }

            // Each condition is one `when` wrapper; the client disables what a closed one holds.
            $depth = count($field->showIf);
            foreach ($field->showIf as $other => $expected) {
                $control = Component::make('when', $idPrefix . '-' . $field->name . '-' . --$depth)
                    ->props(['field' => $other, 'value' => implode(',', (array) $expected), 'depth' => $depth])
                    ->children([$control]);
            }

            if ($field->half && $pending === $field->showIf) {
                $out[] = Component::make('grid', $idPrefix . '-' . $field->name . '-pair')
                    ->props(['columns' => 2])
                    ->children([array_pop($out), $control]);
                $pending = null;

                continue;
            }

            $out[] = $control;
            $pending = $field->half ? $field->showIf : null;
        }

        return $out;
    }

    /** @param array<int|string, string> $options */
    private static function control(Field $field, string $label, array $options, bool $checkboxes): Component
    {
        $control = match ($field->type) {
            Field::TEXTAREA => Textarea::make($field->name, $label),
            Field::NUMBER => Input::make($field->name, $label)
                ->type('number')
                ->prop('min', $field->min)
                ->prop('max', $field->max),
            Field::SELECT => Select::make($field->name, $label)->options($options)->groups($field->groups),
            Field::SEGMENT => ButtonGroup::make($field->name, $label)->options($options),
            Field::MULTI => count($options) <= Field::CHECKLIST_MAX
                ? Chips::make($field->name, $label)->options($options)->checklist($field->groups)
                : Select::make($field->name, $label)->options($options)->multiple()->groups($field->groups),
            Field::TOGGLE => $checkboxes
                ? CheckBox::make($field->name, $label)
                : SwitchField::make($field->name, $label),
            Field::DATE => DatePicker::make($field->name, $label),
            default => Input::make($field->name, $label)->prop('maxlength', $field->maxLength()),
        };
        $control->required($field->required && $field->type !== Field::TOGGLE);
        if ($field->value !== null) {
            $control->value(match (true) {
                is_bool($field->value), is_array($field->value) => $field->value,
                default => (string) $field->value,
            });
        }
        if ($field->description !== '') {
            $control->help((string) __($field->description));
        }

        return $control;
    }
}
