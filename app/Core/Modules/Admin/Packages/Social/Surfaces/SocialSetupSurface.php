<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Surfaces;

use Flute\Admin\Packages\Social\Handlers\ConnectProviderAction;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Connect modal: the minimum each provider needs; Telegram's client id is prefilled from the saved bot token.
 * Steam: the Web API key from site settings, which the Steam provider reads.
 */
final class SocialSetupSurface implements AdminSurface
{
    public const ID = 'social.setup';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.socials');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('connectProvider')
                ->authorize('admin.socials')
                ->handler(ConnectProviderAction::class),
        );
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.socials';
    }

    public function render(PageContext $context): ?string
    {
        $catalog = new SocialDriverCatalog();
        $driver = (string) $context->input('driver', '');

        if (!array_key_exists($driver, $catalog->allDrivers())) {
            return null;
        }

        $label = $catalog->labelFor($driver);
        $existing = SocialNetwork::findOne(['key' => $driver]);
        $settings = $existing?->getSettings() ?? [];
        $isSteam = $driver === 'Steam';
        $saved = static fn(mixed $stored): bool => is_scalar($stored) && (string) $stored !== '';

        $form = Form::make('social-setup-form')->action(
            '/admin/ui/action?_surface=' . self::ID . '&_action=connectProvider',
        );
        $form->child(Hidden::make('driver')->value($driver));

        if ($isSteam) {
            $form->child(
                Input::make('steam_api', __('admin-social.setup.steam_key'))
                    ->required(!$saved(config('app.steam_api', '')))
                    ->placeholder($saved(config('app.steam_api', '')) ? '••••••••' : 'XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX')
                    ->help(__('admin-social.setup.steam_key_help'))
                    ->value(''),
            );
        } else {
            $form->child(
                Input::make('client_id', __('admin-social.labels.client_id'))
                    ->required()
                    ->value((string) ( $settings['id'] ?? $this->suggestedClientId($driver) )),
            );
            $form->child(
                Input::make('client_secret', __('admin-social.labels.client_secret'))
                    ->type('password')
                    ->required(!$saved($settings['secret'] ?? null))
                    ->placeholder($saved($settings['secret'] ?? null) ? '••••••••' : '')
                    ->value(''),
            );
        }

        $form->child(Component::make('button', 'social-setup-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'label' => 'admin-social.setup.submit',
        ]));

        $guide = view('admin-social::setup-guide', [
            'driver' => $driver,
            'label' => $label,
            'console' => $catalog->featured[$driver] ?? null,
            'steam' => $isSteam,
        ])->render();

        $nodes = [
            Component::make('page-header', 'social-setup-header')->props([
                'title' => __('admin-social.setup.title', [':name' => $label]),
                'icon' => $catalog->iconFor($driver),
            ]),
            Component::make('raw', 'social-setup-guide')->props(['html' => $guide]),
        ];

        if (!$isSteam) {
            // Both redirect URIs: sign-in and "link to an existing profile" (HandlesProviderInit).
            $nodes[] = Component::make('copy-row', 'social-setup-callback')->props([
                'label' => 'admin-social.fields.redirect_uri.auth',
                'value' => (string) url('social/' . $driver),
            ]);
            $nodes[] = Component::make('copy-row', 'social-setup-callback-bind')->props([
                'label' => 'admin-social.fields.redirect_uri.bind',
                'value' => (string) url('profile/social/bind/' . $driver),
            ]);
        }

        $nodes[] = $form;

        return AdminUI::renderer()->render(Schema::make($nodes));
    }

    /** Telegram's login client id is the bot id: the part of the bot token before the colon. */
    private function suggestedClientId(string $driver): string
    {
        if ($driver !== 'Telegram') {
            return '';
        }

        $botId = strstr((string) config('app.telegram_bot_token', ''), ':', true);

        return is_string($botId) && ctype_digit($botId) ? $botId : '';
    }
}
