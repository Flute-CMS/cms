<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Providers;

use Flute\Core\Auth\Controllers\ReauthController;
use Flute\Core\Listeners\DefaultRoleListener;
use Flute\Core\Modules\Auth\Controllers\AuthController;
use Flute\Core\Modules\Auth\Controllers\OwnerRecoveryController;
use Flute\Core\Modules\Auth\Controllers\PasswordResetController;
use Flute\Core\Modules\Auth\Middlewares\ModalAuthMiddleware;
use Flute\Core\Modules\Auth\Middlewares\RegisterMiddleware;
use Flute\Core\Modules\Auth\Middlewares\StandardAuthMiddleware;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\AuthService;
use Flute\Core\Modules\Auth\Services\SocialService;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\AbstractServiceProvider;

class AuthServiceProvider extends AbstractServiceProvider
{
    /** First path segments of the auth pages, for features that must leave them alone. */
    public const PAGE_PATHS = [
        '/login',
        '/register',
        '/forgot-password',
        '/reset',
        '/confirm',
        '/confirm-email',
        '/social/supplement',
        OwnerRecoveryController::PATH,
    ];

    /** Whole segments only: `/register` is an auth page, a site page `/registration-rules` is not. */
    public static function isPage(string $path): bool
    {
        $path = '/' . trim($path, '/');

        foreach (self::PAGE_PATHS as $page) {
            if ($path === $page || str_starts_with($path, $page . '/')) {
                return true;
            }
        }

        return false;
    }

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            AuthenticationService::class => \DI\autowire(),
            AuthService::class => \DI\autowire(),
            SocialService::class => \DI\create(),
            'auth' => \DI\get(AuthService::class),
            'social' => \DI\get(SocialService::class),
            \Flute\Core\Modules\Auth\Wire\LoginFlow::class => \DI\autowire(),
            \Flute\Core\Modules\Auth\Wire\LoginWireSurface::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        // The link holds while sign-in is switched off or the site is not installed yet.
        router()->address('login', '/login');

        // Discord role connections are written with the member's own token.
        $container->get(\Flute\Core\Auth\SocialTokens::class)->require('Discord', 'role_connections.write');

        if (is_installed()) {
            router()->registerAttributeRoutes([cms_path(
                'Auth/Controllers',
                true,
            )], 'Flute\\Core\\Modules\\Auth\\Controllers');

            $this->registerFeatureFlaggedRoutes();

            // In code, not only in config: a site's saved rate_limit.php never gets a new list entry.
            $container->get(FailClosedRoutes::class)->register('auth.owner-recovery', ltrim(
                OwnerRecoveryController::PATH,
                '/',
            ));

            /** @var RouterInterface $router */
            $router = $container->get(RouterInterface::class);

            $router->registerAttributeRoutesFromClass(ReauthController::class);

            events()->addListener(\Flute\Core\Modules\Auth\Events\UserRegisteredEvent::NAME, [
                DefaultRoleListener::class,
                'handle',
            ]);
        }
    }

    /** Programmatic, not #[Route]: these routes must not exist at all while their feature flag is off. */
    private function registerFeatureFlaggedRoutes(): void
    {
        if (!config('app.auth_enabled', true)) {
            return;
        }

        router()->group(['middleware' => 'guest'], static function (RouterInterface $router) {
            $router
                ->get('/login', [AuthController::class, 'getLogin'])
                ->middleware([ModalAuthMiddleware::class, 'ban.check:' . BanCheckMiddleware::SIGN_IN])
                ->name('login');
            $router->get('/register', [AuthController::class, 'getRegister'])->middleware([
                StandardAuthMiddleware::class,
                RegisterMiddleware::class,
            ]);

            if (config('auth.reset_password')) {
                $router->group(['middleware' => 'ban.check:' . BanCheckMiddleware::SIGN_IN], static function (
                    RouterInterface $router,
                ) {
                    $router->get('/forgot-password', [PasswordResetController::class, 'getReset']);
                    $router->get('/reset/{token}', [PasswordResetController::class, 'getResetWithToken']);
                });
            }
        });
    }
}
