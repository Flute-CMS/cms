<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Handlers\SavePanelConnectionAction;
use Flute\Admin\Packages\Server\Support\PanelType;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\CheckBox;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Create/edit drawer for any connection; secrets are never echoed back, an empty key field keeps the stored one.
 */
final class PanelConnectionSurface implements AdminSurface
{
    public const ID = 'panel.connection';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.servers');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('save')
                ->authorize('admin.servers')
                ->requiresElevation()
                ->handler(SavePanelConnectionAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?PanelConnection
    {
        $id = (int) $context->input('id');

        return $id > 0 ? PanelConnection::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.servers';
    }

    public function render(PageContext $context): ?string
    {
        $connection = $this->resolveRecord($context);
        $isEdit = $connection !== null;

        $typeKey = $isEdit
            ? $connection->type
            : (string) $context->input('provider', PanelConnection::TYPE_PTERODACTYL);
        $type = PanelTypeCatalog::get($typeKey) ?? PanelTypeCatalog::get(PanelConnection::TYPE_PTERODACTYL);

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => $isEdit
                ? __('admin-server.panel.edit_title', ['%name%' => $connection->name])
                : __('admin-server.panel.create_title_named', ['%label%' => $type->label]),
            'icon' => 'sl.linear.plug-circle',
        ]);

        $fields = [];

        if ($isEdit) {
            $fields[] = Hidden::make('id')->value((string) $connection->id);
        } else {
            $fields[] = Hidden::make('type')->value($type->key);
        }

        $fields[] = Input::make('name', __('admin-server.panel.fields.name.label'))
            ->type('text')
            ->required()
            ->value($isEdit ? $connection->name : '');

        $fields = array_merge($fields, $this->credentialFields($type, $connection));

        $fields[] = SwitchField::make('enabled', __('admin-server.fields.enabled.label'))->value(
            $isEdit ? $connection->enabled : true,
        );

        $fields[] = Component::make('button', 'panel-conn-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'def.create',
        ]);

        $rules = ['name' => ['required', 'max:255']];
        if ($type->credentialKind === PanelTypeCatalog::KIND_TOKEN) {
            if (!$isEdit) {
                $rules['token'] = ['required'];
            }
        } else {
            $rules['url'] = ['required', 'max:255'];
        }

        $form = Form::make('panel-connection-form')
            ->action((string) url(
                '/admin/ui/action?_surface=' . self::ID . '&_action=save' . ( $isEdit ? '&id=' . $connection->id : '' ),
            ))
            ->method('post')
            ->fields($fields)
            ->rules($rules);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }

    /**
     * Credential inputs for the type's kind. Secret fields render a masked
     * placeholder on edit and stay empty (submitting empty keeps the stored value).
     *
     * @return list<mixed>
     */
    private function credentialFields(PanelType $type, ?PanelConnection $connection): array
    {
        $isEdit = $connection !== null;
        $masked = static fn(?string $stored, string $empty): string => $isEdit && (string) $stored !== ''
            ? '••••••••'
            : $empty;
        // An empty key field keeps the stored key, so removing one takes this box.
        $clear = static fn(string $field, ?string $stored): array => (
            $isEdit && (string) $stored !== ''
                ? [CheckBox::make($field . SettingsPersister::CLEAR_SUFFIX, __('def.clear_stored_secret'))]
                : []
        );

        $urlField = static fn(): Input => Input::make('url', __('admin-server.import.fields.panel_url.label'))
            ->type('text')
            ->placeholder('https://panel.example.com')
            ->help(__('admin-server.import.fields.panel_url.help'))
            ->required()
            ->value($isEdit ? $connection->url : '');

        switch ($type->credentialKind) {
            case PanelTypeCatalog::KIND_URL_TOKEN:
                return [
                    $urlField(),
                    Input::make('token', __('admin-server.creds.token.label'))
                        ->type('password')
                        ->placeholder($masked($connection?->client_key, __('admin-server.creds.token.placeholder')))
                        ->help(__('admin-server.creds.token.help')),
                    ...$clear('token', $connection?->client_key),
                ];
            case PanelTypeCatalog::KIND_URL_USER_KEY:
                return [
                    $urlField(),
                    Input::make('username', __($type->userLabelKey()))
                        ->type('text')
                        ->placeholder(__('admin-server.creds.username.placeholder'))
                        ->help(__($type->userHelpKey()))
                        ->value($isEdit ? (string) $connection->application_key : ''),
                    Input::make('key', __($type->secretLabelKey()))
                        ->type('password')
                        ->placeholder($masked($connection?->client_key, __('admin-server.creds.key.placeholder')))
                        ->help(__($type->secretHelpKey())),
                    ...$clear('key', $connection?->client_key),
                ];
            case PanelTypeCatalog::KIND_TOKEN:
                return [
                    Input::make('token', __('admin-server.creds.token.label'))
                        ->type('password')
                        ->placeholder($masked($connection?->client_key, __('admin-server.creds.token.placeholder')))
                        ->help(__('admin-server.creds.token.help')),
                    ...$clear('token', $connection?->client_key),
                ];
            default:
                return [
                    $urlField(),
                    Input::make('application_key', __('admin-server.panel.fields.application_key.label'))
                        ->type('password')
                        ->placeholder($masked($connection?->application_key, 'ptla_…'))
                        ->help(__('admin-server.panel.fields.application_key.help')),
                    ...$clear('application_key', $connection?->application_key),
                    Input::make('client_key', __('admin-server.panel.fields.client_key.label'))
                        ->type('password')
                        ->placeholder($masked($connection?->client_key, 'ptlc_…'))
                        ->help(__('admin-server.panel.fields.client_key.help')),
                    ...$clear('client_key', $connection?->client_key),
                ];
        }
    }
}
