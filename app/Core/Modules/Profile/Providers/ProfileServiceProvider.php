<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Providers;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Controllers\ProfileFramesController;
use Flute\Core\Modules\Profile\Controllers\ProfileIndexController;
use Flute\Core\Modules\Profile\Controllers\ProfileRedirectController;
use Flute\Core\Modules\Profile\Middlewares\UserExistsMiddleware;
use Flute\Core\Modules\Profile\NameDecorations;
use Flute\Core\Modules\Profile\Services\ProfileEditTabService;
use Flute\Core\Modules\Profile\Services\ProfileOverviewService;
use Flute\Core\Modules\Profile\Services\ProfileTabService;
use Flute\Core\Modules\Profile\Support\ProfileOverviewSection;
use Flute\Core\Modules\Profile\Surfaces\GameLinkMenuItem;
use Flute\Core\Modules\Profile\Tabs\Edit\AccountTab;
use Flute\Core\Modules\Profile\Tabs\Edit\AppearanceTab;
use Flute\Core\Modules\Profile\Tabs\Edit\MainTab;
use Flute\Core\Modules\Profile\Tabs\Edit\NotificationsTab;
use Flute\Core\Modules\Profile\Tabs\Edit\PaymentsTab;
use Flute\Core\Modules\Profile\Tabs\Edit\SocialTab;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\ActivityCard;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\DevicesCard;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\GameLinkCard;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\PaymentsCard;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\SecurityCard;
use Flute\Core\Modules\Profile\Tabs\Index\OverviewTab;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Modules\Profile\Wire\BalanceHistorySurface;
use Flute\Core\Modules\Profile\Wire\PaymentsSurface;
use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
use Flute\Core\Modules\Profile\Wire\UserSettingsSurface;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;

class ProfileServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            ProfileTabService::class => \DI\create(),
            ProfileOverviewService::class => \DI\create(),
            UserCard::class => \DI\autowire(),
            NameDecorations::class => \DI\autowire(),
            UserSettingsSurface::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (is_installed()) {
            router()->registerAttributeRoutes([cms_path(
                'Profile/Controllers',
                true,
            )], 'Flute\\Core\\Modules\\Profile\\Controllers');
            $this->registerProfileLookupRoutes();

            $container->get(ProfileTabService::class)->registerTab(new OverviewTab());

            $this->registerOverview($container->get(ProfileOverviewService::class));
            $container->get(SurfaceRegistry::class)->add(SurfaceKeys::USER_MENU_ITEM, GameLinkMenuItem::class);

            $profileEditTab = $container->get(ProfileEditTabService::class);
            $profileEditTab->register(new MainTab());
            $profileEditTab->register(new AccountTab());
            if (config('app.change_theme')) {
                $profileEditTab->register(new AppearanceTab());
            }
            $profileEditTab->register(new SocialTab());
            $profileEditTab->register(new NotificationsTab());
            $profileEditTab->register(new PaymentsTab());

            $this->registerNativeWireSurface($container);
        }
    }

    protected function registerOverview(ProfileOverviewService $overview): void
    {
        $privately = static fn($user) => (
            user()->isLoggedIn()
            && ( user()->id === $user->id || user()->can('admin.users') || user()->can('admin.users.view') )
        );

        $overview->registerSection(
            new ProfileOverviewSection('general', __('profile.overview.section_general'), 'sl.linear.user-id', 0),
        );
        $overview->registerSection(
            new ProfileOverviewSection(
                'payments',
                __('profile.overview.payments.title'),
                'sl.linear.bill-list',
                10,
                $privately,
            ),
        );
        $overview->registerSection(
            new ProfileOverviewSection(
                'activity',
                __('profile.overview.activity.title'),
                'sl.linear.history',
                15,
                $privately,
            ),
        );
        $overview->registerSection(
            new ProfileOverviewSection(
                'devices',
                __('profile.overview.devices_section.title'),
                'sl.linear.devices',
                20,
                $privately,
            ),
        );

        $overview->registerCard(new SecurityCard());
        $overview->registerCard(new PaymentsCard());
        $overview->registerCard(new ActivityCard());
        $overview->registerCard(new DevicesCard());
        $overview->registerCard(new GameLinkCard());
    }

    protected function registerNativeWireSurface(\DI\Container $container): void
    {
        if (!$container->has(WireRegistry::class)) {
            return;
        }

        $registry = $container->get(WireRegistry::class);
        $registry->lazy(ProfileEditSurface::ID, ProfileEditSurface::class);
        $registry->lazy(BalanceHistorySurface::SURFACE_ID, BalanceHistorySurface::class);
        $registry->lazy(PaymentsSurface::SURFACE_ID, PaymentsSurface::class);

        $registry->lazy(UserSettingsSurface::ID, UserSettingsSurface::class);
        $registry->register(new QuickActionSurface(UserCard::ACTIONS_SURFACE, self::userActions(...)));
    }

    /**
     * @return list<array{action: \Flute\Core\Players\Values\QuickAction, run: callable(FluteRequest): mixed}>
     */
    private static function userActions(PageContext $context): array
    {
        $id = (int) $context->input('user', 0);
        $subject = $id > 0 ? User::findByPK($id) : null;
        if (!$subject instanceof User) {
            return [];
        }

        $viewer = user()->getCurrentUser();
        $can = Audience::gate($viewer);
        if ($subject->hidden && !Audience::isOwner($viewer, $subject) && !Audience::isStaff($can)) {
            return [];
        }

        return array_map(
            static fn(array $entry): array => [
                'action' => $entry['action'],
                'run' => static fn(FluteRequest $request): mixed => $entry['provider']->handle($subject, $request),
            ],
            app(UserCard::class)->actions($subject, $viewer, $can),
        );
    }

    /**
     * Registered in code after the attribute scan: the router takes the first registered match, and these patterns overlap the attribute routes.
     */
    private function registerProfileLookupRoutes(): void
    {
        router()
            ->get('/profile/{id}', [ProfileIndexController::class, 'index'])
            ->middleware([
                UserExistsMiddleware::class,
                'site_mode:profile',
            ])
            ->name('profile.show');
        // Public, outside the controller's /profile/ + auth attribute group.
        router()->get('/cosmetics/nick-styles.css', [ProfileFramesController::class, 'nickStyles']);
        router()->get('/profile/{id}/mini', [ProfileIndexController::class, 'mini'])->middleware('site_mode:profile');
        router()->get('/profile/search/{value}', [ProfileRedirectController::class, 'search'])->middleware([
            'throttle',
            'site_mode:profile',
        ]);
    }
}
