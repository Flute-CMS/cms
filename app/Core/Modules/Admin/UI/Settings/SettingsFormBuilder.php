<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

use Flute\Admin\UI\Form\Field;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\CheckBox;
use Flute\Admin\UI\Form\Fields\Chips;
use Flute\Admin\UI\Form\Fields\Color;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Media;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Radio;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Fields\ValueList;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Localization\LocaleText;

final class SettingsFormBuilder
{
    public function build(SettingsRegistry $registry, string $sectionId, string $action): Component
    {
        $definitions = $registry->definitionsFor($sectionId);

        $form = Form::make('settings-' . $sectionId . '-form')
            ->action($action)
            ->method('post');

        $form->child(Hidden::make('_section')->value($sectionId));
        $docs = $registry->section($sectionId)->docs ?? [];

        foreach ($this->grouped($definitions, 'basic') as $groupLabel => $groupDefinitions) {
            $form->child($this->groupComponent($sectionId, (string) $groupLabel, $groupDefinitions, false)->prop(
                'docs',
                isset($docs[$groupLabel]) ? Docs::url($docs[$groupLabel]) : null,
            ));
        }

        $advanced = $this->grouped($definitions, 'advanced');
        if ($advanced !== []) {
            $advancedDefinitions = array_merge(...array_values($advanced));
            $form->child($this->groupComponent($sectionId, 'def.more_options', $advancedDefinitions, true));
        }

        return $form;
    }

    /**
     * @param list<SettingDefinition> $definitions
     * @return array<string, list<SettingDefinition>>
     */
    private function grouped(array $definitions, string $tier): array
    {
        $groups = [];
        foreach ($definitions as $definition) {
            if ($definition->tier !== $tier) {
                continue;
            }
            $groups[$definition->group][] = $definition;
        }

        return $groups;
    }

    /**
     * @param list<SettingDefinition> $definitions
     */
    private function groupComponent(string $sectionId, string $label, array $definitions, bool $advanced): Component
    {
        $group = Component::make(
            'settings-group',
            'settings-' . $sectionId . '-' . md5($label . ( $advanced ? '-adv' : '' )),
        )->props(['title' => $label, 'advanced' => $advanced]);

        $this->nestByConditions($group, $definitions, 0);

        return $group;
    }

    /**
     * Nests definitions into chained when components, one level per condition layer.
     *
     * @param list<SettingDefinition> $definitions
     */
    private function nestByConditions(Component $parent, array $definitions, int $depth): void
    {
        foreach ($this->runs($definitions, static function (SettingDefinition $d) use ($depth): ?array {
            $stack = $d->conditionStack();

            return $stack[$depth] ?? null;
        }) as [$key, $run]) {
            if ($key === null) {
                foreach ($run as $definition) {
                    $parent->child($this->lockWrap($definition));
                }

                continue;
            }

            $when = $this->whenComponent($key, $depth);
            $this->nestByConditions($when, $run, $depth + 1);
            $parent->child($when);
        }
    }

    /**
     * Split a definition list into consecutive runs sharing the same key.
     *
     * @param list<SettingDefinition> $definitions
     * @param callable(SettingDefinition): ?array{0: string, 1: ?string} $keyOf
     * @return list<array{0: ?array{0: string, 1: ?string}, 1: list<SettingDefinition>}>
     */
    private function runs(array $definitions, callable $keyOf): array
    {
        $runs = [];
        $currentKey = null;
        $current = [];

        foreach ($definitions as $definition) {
            $key = $keyOf($definition);
            if ($current !== [] && $key !== $currentKey) {
                $runs[] = [$currentKey, $current];
                $current = [];
            }
            $currentKey = $key;
            $current[] = $definition;
        }

        if ($current !== []) {
            $runs[] = [$currentKey, $current];
        }

        return $runs;
    }

    /** @param array{0: string, 1: ?string} $key */
    private function whenComponent(array $key, int $depth = 0): Component
    {
        return Component::make('when')->props([
            'field' => $key[0],
            'value' => $key[1],
            'depth' => $depth,
        ]);
    }

    /**
     * Wraps a locked field in a settings-lock shell so the client can dim it and show the reason.
     */
    private function lockWrap(SettingDefinition $definition): Component|Field
    {
        $field = $this->field($definition);
        $clear = $this->clearStoredSecret($definition);
        $children = $clear === null ? [$field] : [$field, $clear];

        if ($definition->lockField === '') {
            return $clear === null ? $field : Component::make('stack')->props(['gap' => 'sm'])->children($children);
        }

        return Component::make('field-lock')
            ->props([
                'field' => $definition->lockField,
                'value' => $definition->lockValue,
                'hint' => $definition->lockHint,
                'actionHref' => $definition->lockAction[0] ?? '',
                'actionLabel' => $definition->lockAction[1] ?? '',
            ])
            ->children($children);
    }

    /** Leaving a secret empty keeps it, so removing a stored one takes this box (SettingsPersister::keepsSecret). */
    private function clearStoredSecret(SettingDefinition $definition): ?CheckBox
    {
        $stored = $definition->control === 'password' ? $this->resolveValue($definition) : '';

        return is_string($stored) && $stored !== ''
            ? CheckBox::make($definition->inputBaseName() . SettingsPersister::CLEAR_SUFFIX, 'def.clear_stored_secret')
            : null;
    }

    private function field(SettingDefinition $definition): Field
    {
        $label = $definition->label !== '' ? $this->translate($definition->label) : $definition->input;
        // Option names may come as translation keys, like the field's own label.
        $options = array_map(fn(mixed $name): mixed => is_string($name)
            ? $this->translate($name)
            : $name, $definition->resolveOptions());

        // A select over entities (`props(['source' => 'roles'])`) is the unified picker.
        $picker =
            isset($definition->props['source']) && in_array($definition->control, ['select', 'multiselect'], true);

        $field = $picker
            ? Picker::make($definition->input, $label)
                ->options($options)
                ->multiple($definition->control === 'multiselect')
            : match ($definition->control) {
                'switch' => SwitchField::make($definition->input, $label),
                'chips' => Chips::make($definition->input, $label)->options($options),
                'list' => ValueList::make($definition->input, $label),
                'repeater' => Repeater::make($definition->input, $label),
                'buttongroup' => ButtonGroup::make($definition->input, $label)->options($options),
                'radio' => Radio::make($definition->input, $label)->options($options),
                'select' => Select::make($definition->input, $label)->options($options),
                'multiselect' => Select::make($definition->input, $label)
                    ->options($options)
                    ->multiple()
                    ->searchable('auto'),
                'textarea' => Textarea::make($definition->input, $label),
                'richtext' => Textarea::make($definition->input, $label)->rows(6)->prop('editor', 'richtext'),
                'color' => Color::make($definition->input, $label),
                'date' => DatePicker::make($definition->input, $label),
                'datetime' => DatePicker::make($definition->input, $label)->withTime(),
                'icon' => Icon::make($definition->input, $label),
                'media' => Media::make($definition->input, $label),
                'number', 'url', 'password', 'email' => Input::make(
                    $definition->input,
                    $label,
                )->type($definition->control),
                default => Input::make($definition->input, $label),
            };

        // A single select with a default always holds a value: emptying it would save nothing meaningful.
        if (
            $field instanceof Select
            && $definition->control === 'select'
            && !in_array($definition->default, [null, ''], true)
        ) {
            $field->allowEmpty(false);
        }
        if ($definition->help !== '') {
            $field->help($definition->help);
        }
        if ($definition->placeholder !== '') {
            $field->placeholder($this->translate($definition->placeholder));
        }
        if ($definition->required) {
            $field->required();
        }
        foreach ($definition->props as $prop => $value) {
            $field->prop($prop, $value);
        }

        if ($definition->translatable && ( $field instanceof Input || $field instanceof Textarea )) {
            $field->translatable()->value(LocaleText::configMap($definition->key));

            return $field;
        }

        if ($definition->control === 'password') {
            // Never into the page: an empty post keeps the stored secret (SettingsPersister::keepsSecret).
            $stored = $this->resolveValue($definition);
            $field->value('');

            if (is_scalar($stored) && (string) $stored !== '') {
                $field->placeholder('••••••••');
                $field->required(false);
            }

            return $field;
        }

        $field->value($this->resolveValue($definition));

        return $field;
    }

    private function translate(string $key): string
    {
        return function_exists('__') ? (string) __($key) : $key;
    }

    private function resolveValue(SettingDefinition $definition): mixed
    {
        $value = $definition->hasValue
            ? $definition->value
            : ( function_exists('config') ? config($definition->key, $definition->default) : $definition->default );

        if ($definition->control === 'switch') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        if ($definition->control === 'buttongroup' && is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (in_array($definition->control, ['multiselect', 'tags', 'chips'], true)) {
            // Flatten nested junk (e.g. [['']]) left by older saves.
            if (!is_array($value)) {
                return $value === '' || $value === null ? [] : [(string) $value];
            }
            $flat = [];
            $stack = array_values($value);
            while ($stack !== []) {
                $item = array_shift($stack);
                if (is_array($item)) {
                    foreach ($item as $nested) {
                        $stack[] = $nested;
                    }
                    continue;
                }
                if ($item === null || $item === '' || !is_scalar($item)) {
                    continue;
                }
                $flat[] = (string) $item;
            }

            return $flat;
        }

        if ($definition->control === 'repeater') {
            return is_array($value) ? $value : [];
        }

        if (is_array($value)) {
            return implode(', ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
