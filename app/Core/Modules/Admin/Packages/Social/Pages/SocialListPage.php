<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Pages;

use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\Packages\Social\Handlers\CreateSocialAction;
use Flute\Admin\Packages\Social\Handlers\DeleteSocialAction;
use Flute\Admin\Packages\Social\Handlers\EditSocialAction;
use Flute\Admin\Packages\Social\Handlers\ToggleSocialAction;
use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Packages\Social\Support\ProviderCards;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\Packages\Social\Support\SteamAuthProvisioner;
use Flute\Admin\Packages\Social\Surfaces\SocialSetupSurface;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Login providers: one card per provider; Connect opens a small setup modal, Settings opens the full form.
 */
final class SocialListPage extends Page
{
    use ClearsSocialCache;

    public function title(): ?string
    {
        return 'admin-social.title.social';
    }

    public function permission(): string|array|null
    {
        return 'admin.socials.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $header = Component::make('page-header', 'socials-header')->props([
            'title' => 'admin-social.title.social',
            'description' => 'admin-social.title.description',
            'icon' => 'sl.linear.login-3',
            'docs' => 'users/sign-in#oauth',
        ]);
        if ($ctx->can('admin.socials')) {
            $header->child(Component::make('button', 'socials-add')->props([
                'label' => 'admin-social.providers.add',
                'icon' => 'sl.linear.add-circle',
                'variant' => 'primary',
                'action' => 'createSocial',
            ]));
        }

        $rows = ProviderCards::rows(new SocialDriverCatalog());
        $catalog = new SocialDriverCatalog();
        $more = $ctx->can('admin.socials') ? $catalog->availableDrivers(array_column($rows, 'key')) : [];
        $cards = Component::make('raw', 'socials-providers')->props([
            'html' => view('admin-social::providers', [
                'rows' => $rows,
                'more' => array_map(static fn(string $key): array => [
                    'label' => $more[$key],
                    'icon' => $catalog->iconFor($key),
                ], array_keys($more)),
            ])->render(),
        ]);

        return Schema::make([$header, ...self::discordBotHint($ctx, $rows), $cards]);
    }

    /**
     * @param list<array{key: string, state: string, id: ?int}> $rows
     * @return list<Component>
     */
    private static function discordBotHint(PageContext $ctx, array $rows): array
    {
        if (!OnboardingState::hintOpen('socials-discord-bot') || !$ctx->can('admin.socials')) {
            return [];
        }

        $connected = array_filter(
            $rows,
            static fn(array $row): bool => $row['key'] === DiscordApi::PROVIDER && $row['state'] === 'connected',
        );
        if ($connected === [] || DiscordApi::settings()['token'] !== '') {
            return [];
        }

        return [
            Component::make('hint', 'socials-discord-bot')
                ->props([
                    'key' => 'socials-discord-bot',
                    'icon' => 'si.brands.discord',
                    'title' => 'admin-social.hints.discord_bot',
                    'text' => 'admin-social.hints.discord_bot_text',
                ])
                ->child(Component::make('button', 'socials-discord-bot-open')->props([
                    'label' => 'admin-social.hints.discord_bot_action',
                    'variant' => 'secondary',
                    'href' => (string) url(DiscordState::URL),
                ])),
        ];
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $record = static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? SocialNetwork::findByPK($id)
            : null;

        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('createSocial')->authorize('admin.socials')->handler(CreateSocialAction::class),
        );

        $registry->register(ActionDescriptor::make('setupProvider')
            ->authorize('admin.socials')
            ->readOnly()
            ->handler(static fn(PageContext $c): ActionResult => match (true) {
                // Telegram sign-in rides on the site bot: its one wizard sets both up.
                $c->input('driver') === 'Telegram' && $c->can('admin.boss')
                    => ActionResult::make()->location(TelegramState::stepUrl(
                    TelegramState::connected() ? 'login' : 'bot',
                )),
                // The bot wizard's first step stores the same application keys, so they are asked in one place.
                $c->input('driver') === DiscordApi::PROVIDER => ActionResult::make()->location(
                    DiscordState::stepUrl('app') . '&from=socials',
                ),
                default => ActionResult::make()->openSurface(SocialSetupSurface::ID, [
                    'type' => 'modal',
                    'driver' => (string) $c->input('driver', ''),
                ]),
            }));

        // Steam key already in Settings, provider not created yet: one click.
        $registry->register(ActionDescriptor::make('enableSteam')
            ->authorize('admin.socials')
            ->handler(function (): ActionResult {
                ( new SteamAuthProvisioner() )->ensureFor((string) config('app.steam_api', ''));
                $this->clearSocialCache();

                return ActionResult::make()
                    ->toast(__('admin-social.setup.connected', [':name' => 'Steam']), 'success')
                    ->reload('socials-providers');
            }));

        $registry->register(
            ActionDescriptor::make('editSocial')
                ->authorize('admin.socials')
                ->authorizeRecord($record, 'socials.update', 'admin.socials')
                ->handler(EditSocialAction::class),
        );

        $registry->register(
            ActionDescriptor::make('toggleSocial')
                ->authorize('admin.socials')
                ->authorizeRecord($record, 'socials.toggle', 'admin.socials')
                ->handler(ToggleSocialAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteSocial')
                ->authorize('admin.socials')
                ->authorizeRecord($record, 'socials.delete', 'admin.socials')
                ->handler(DeleteSocialAction::class),
        );

        return $registry;
    }
}
