<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Surfaces;

use Flute\Admin\Packages\ApiIntegrations\Support\OAuthClientOptions;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Chips;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\ValueList;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Api\OAuth\OAuthScopes;
use Flute\Core\Database\Entities\OAuthClient;

/**
 * Shared form for the OAuth client create/edit modals: name, kind of app, return
 * addresses and what it may access; the sign-in methods sit under "More options".
 */
final class OAuthClientFormBuilder
{
    public const FORM_ID = 'oauth-client-form';

    private const L = 'admin-api-integrations.oauth.fields.';

    public static function build(?OAuthClient $client, string $action): Component
    {
        $isEdit = $client !== null;

        $nameField = Input::make('name', __(self::L . 'name.label'))
            ->type('text')
            ->placeholder(__(self::L . 'name.placeholder'))
            ->help(__(self::L . 'name.help'))
            ->required();

        $typeField = ButtonGroup::make('confidential', __(self::L . 'confidential.label'))
            ->options([
                '1' => __(self::L . 'confidential.server'),
                '0' => __(self::L . 'confidential.public'),
            ])
            ->help(__(self::L . 'confidential.help'))
            ->value($isEdit && !$client->confidential ? '0' : '1');

        $redirectField = ValueList::make('redirect_uris', __(self::L . 'redirect_uris.label'))
            ->prop('type', 'url')
            ->placeholder('https://')
            ->help(__(self::L . 'redirect_uris.help'))
            ->required()
            ->value($isEdit ? $client->redirectUris : []);

        $scopesField = Picker::make('scopes', __(self::L . 'scopes.label'))
            ->options(OAuthClientOptions::scopeOptions())
            ->help(__(self::L . 'scopes.help'))
            ->value($isEdit ? $client->scopes : [OAuthScopes::OPENID, OAuthScopes::PROFILE]);

        $grantsField = Chips::make('grants', __(self::L . 'grants.label'))
            ->options(OAuthClientOptions::grantOptions())
            ->help(__(self::L . 'grants.help'))
            ->value($isEdit ? $client->grants : ['authorization_code', 'refresh_token']);

        $submitButton = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'admin-api-integrations.oauth.buttons.add',
        ]);

        return Form::make(self::FORM_ID)
            ->action($action)
            ->prop('creating', !$isEdit)
            ->method('post')
            ->fields([
                $nameField,
                $typeField,
                $redirectField,
                $scopesField,
                Component::make('disclosure', self::FORM_ID . '-more')->children([$grantsField]),
                $submitButton,
            ])
            ->rules([
                'name' => ['required', 'max:255'],
            ]);
    }
}
