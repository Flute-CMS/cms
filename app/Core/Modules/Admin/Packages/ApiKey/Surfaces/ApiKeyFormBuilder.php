<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Surfaces;

use Flute\Admin\Packages\ApiKey\Support\ApiKeyPermissions;
use Flute\Admin\Packages\ApiKey\Support\ApiKeyScopes;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\ScopeMatrix;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\ApiKey;

/**
 * Shared form builder for the API key create/edit modals.
 *
 * Both surfaces render the same form: name, an access preset (read only / full /
 * custom) and, for custom, the per-section grid.
 */
final class ApiKeyFormBuilder
{
    public const FORM_ID = 'apikey-form';

    public static function build(?ApiKey $apiKey, string $action): Component
    {
        $isEdit = $apiKey !== null;

        $nameField = Input::make('name', __('admin-apikey.fields.name.label'))
            ->type('text')
            ->placeholder(__('admin-apikey.fields.name.placeholder'))
            ->required();

        if ($isEdit) {
            $nameField->value($apiKey->name);
        }

        $accessOptions = [];
        foreach (ApiKeyScopes::PRESETS as $preset) {
            $accessOptions[$preset] = __('admin-apikey.access.' . $preset);
        }

        $accessField = ButtonGroup::make('access', __('admin-apikey.access.label'))
            ->options($accessOptions)
            ->value(ApiKeyScopes::presetFor($apiKey));

        // One line about the chosen preset, not a paragraph about all three.
        $accessHints = [];
        foreach (ApiKeyScopes::PRESETS as $preset) {
            $accessHints[] = Component::make('when', self::FORM_ID . '-hint-' . $preset)
                ->props(['field' => 'access', 'value' => $preset])
                ->child(Component::make('raw', self::FORM_ID . '-hint-' . $preset . '-text')->props([
                    'html' =>
                        '<small class="flute-field__help">' . e(__('admin-apikey.access.help_' . $preset)) . '</small>',
                ]));
        }

        $scopesField = ScopeMatrix::make('scopes')
            ->groups(ApiKeyScopes::groups())
            ->state($isEdit ? ApiKeyScopes::stateFor($apiKey) : ApiKeyScopes::presetState('read'));

        // Secondary/legacy: raw permissions for the old non-versioned API. Optional.
        $permissionsField = Picker::make('permissions', __('admin-apikey.fields.permissions.label'))
            ->source('permissions')
            ->help(__('admin-apikey.fields.permissions.help'));

        if ($isEdit) {
            $permissionsField->value(ApiKeyPermissions::selected($apiKey));
        }

        $submitButton = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'admin-apikey.buttons.add',
        ]);

        $form = Form::make(self::FORM_ID)
            ->action($action)
            ->prop('creating', !$isEdit)
            ->method('post')
            ->fields([
                $nameField,
                $accessField,
                ...$accessHints,
                Component::make('when', self::FORM_ID . '-custom')
                    ->props(['field' => 'access', 'value' => 'custom'])
                    ->child($scopesField),
                // Legacy API rights are rarely needed: folded, still posted with the form.
                Component::make('disclosure', self::FORM_ID . '-more')->children([$permissionsField]),
                $submitButton,
            ])
            ->rules([
                'name' => ['required', 'max:255'],
            ]);

        if ($isEdit) {
            $form->bind([
                'name' => $apiKey->name,
                'permissions' => ApiKeyPermissions::selected($apiKey),
            ]);
        }

        return $form;
    }
}
