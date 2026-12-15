<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Surfaces;

use Flute\Admin\Packages\Social\Handlers\ConnectProviderAction;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Database\Entities\SocialNetwork;
use Hybridauth\Provider\GitLab;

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
        } elseif ($driver === 'Apple') {
            $this->appleFields($form, $settings, $saved($settings['secret'] ?? null));
        } else {
            $borrowsGoogle = $catalog->borrowsGoogleKeys($driver);
            $clientId = Input::make('client_id', __('admin-social.labels.client_id'))
                ->required(!$borrowsGoogle)
                ->value((string) ( $settings['id'] ?? $this->suggestedClientId($driver) ));
            $form->child($borrowsGoogle ? $clientId->help(__('admin-social.setup.youtube_google_keys')) : $clientId);
            $form->child(
                Input::make('client_secret', __('admin-social.labels.client_secret'))
                    ->type('password')
                    ->required(
                        !$borrowsGoogle && $catalog->needsSecret($driver) && !$saved($settings['secret'] ?? null),
                    )
                    ->placeholder($saved($settings['secret'] ?? null) ? '••••••••' : '')
                    ->value(''),
            );
            if ($driver === 'GitLab') {
                $form->child(
                    Input::make('base_url', __('admin-social.setup.gitlab_url'))
                        ->placeholder(GitLab::DEFAULT_BASE_URL)
                        ->help(__('admin-social.setup.gitlab_url_help'))
                        ->value((string) ( $settings['base_url'] ?? '' )),
                );
            }
        }

        $form->child(Component::make('button', 'social-setup-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'label' => 'admin-social.setup.submit',
        ]));

        // A row saved under an older key gets the guide of the network; the redirect URIs below keep the saved key.
        $guideDriver = SocialAccounts::canonical($driver);
        $guide = view('admin-social::setup-guide', [
            'driver' => $guideDriver,
            'label' => $label,
            'console' => $catalog->consoleFor($guideDriver),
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

    /**
     * Apple has no client secret to copy: the site signs one from the team, the key id and the .p8 key.
     *
     * @param array<string, mixed> $settings
     */
    private function appleFields(Form $form, array $settings, bool $keySaved): void
    {
        $form->child(
            Input::make('client_id', __('admin-social.setup.apple.services_id'))
                ->required()
                ->placeholder('com.example.signin')
                ->value((string) ( $settings['id'] ?? '' )),
        );
        $form->child(
            Input::make('team_id', __('admin-social.setup.apple.team_id'))
                ->required()
                ->placeholder('ABCDE12345')
                ->value((string) ( $settings['team_id'] ?? '' )),
        );
        $form->child(
            Input::make('key_id', __('admin-social.setup.apple.key_id'))
                ->required()
                ->placeholder('XYZ987ABCD')
                ->value((string) ( $settings['key_id'] ?? '' )),
        );
        $form->child(
            Textarea::make('client_secret', __('admin-social.setup.apple.private_key'))
                ->rows(4)
                ->ai(false)
                ->required(!$keySaved)
                ->placeholder($keySaved ? '••••••••' : '-----BEGIN PRIVATE KEY-----')
                ->help(__('admin-social.setup.apple.private_key_help'))
                ->value(''),
        );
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
