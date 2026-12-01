<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Providers;

use Flute\Core\Modules\Payments\Controllers\PaymentsViewController;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\LegacyDriverBridge;
use Flute\Core\Modules\Payments\Initializers\GatewayInitializer;
use Flute\Core\Modules\Payments\Recipients\AccountRecipientResolver;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Payments\Recipients\SteamRecipientResolver;
use Flute\Core\Modules\Payments\Review\ReviewQueue;
use Flute\Core\Modules\Payments\Review\TransferData;
use Flute\Core\Modules\Payments\Review\TransferGateway;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Modules\Payments\Services\PaymentsCleaner;
use Flute\Core\Modules\Payments\Surfaces\BalanceMenuItem;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Symfony\Component\EventDispatcher\EventDispatcher;

class PaymentServiceProvider extends AbstractServiceProvider
{
    /**
     * Money addresses whose rate limit fails closed when the limiter storage is down.
     * Registered in code: a site's saved config may predate any of them.
     */
    public const FAIL_CLOSED_ROUTES = ['api/payments/*', 'api/lk/handle/*', 'payment/*'];

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            GatewayInitializer::class => \DI\autowire(),
            PaymentsCleaner::class => \DI\autowire(),
            PaymentDriverFactory::class => \DI\autowire(),
            PaymentRecipients::class => \DI\autowire(),
            GatewayRegistry::class => \DI\autowire(),
            GatewayCheckout::class => \DI\autowire(),
            EventJournal::class => \DI\autowire(),
            InvoiceStates::class => \DI\autowire(),
            // Share the processor the legacy path uses: one credit path, one dispatcher.
            GatewayIntake::class => \DI\factory(
                static fn(
                    GatewayRegistry $registry,
                    GatewayInitializer $payments,
                    EventDispatcher $events,
                    EventJournal $journal,
                    InvoiceStates $states,
                ): GatewayIntake => new GatewayIntake($registry, $payments->processor(), $events, $journal, $states),
            ),
            LegacyDriverBridge::class => \DI\factory(
                static fn(GatewayInitializer $payments): LegacyDriverBridge => new LegacyDriverBridge(
                    $payments->processor(),
                ),
            ),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $container->get(FailClosedRoutes::class)->register(...self::FAIL_CLOSED_ROUTES);

        // The link holds wherever the page itself is not registered (a console run, a site not installed yet).
        router()->address('lk', '/lk');
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::USER_MENU_ITEM, BalanceMenuItem::class);
        // Top-up by a transfer to the site's own details, credited by staff from the queue.
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, TransferGateway::class);
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, ReviewQueue::class);
        $container->get(SurfaceRegistry::class)->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, TransferData::class);

        if (!is_installed() || is_cli()) {
            return;
        }

        router()->registerAttributeRoutes([cms_path(
            'Payments/Controllers',
            true,
        )], 'Flute\\Core\\Modules\\Payments\\Controllers');

        // GET /lk adds 'htmx' from config('lk.only_modal'), which a static #[Route] cannot express.
        // No 'auth': guests reach it when guest top-up is on; the controller
        // sends them to login otherwise.
        router()->group(['middleware' => ['site_mode:balance']], static function ($router): void {
            $router->get('/lk', [PaymentsViewController::class, 'index'])->middleware(
                config('lk.only_modal', false) ? 'htmx' : null,
            );
        });

        $surfaces = $container->get(SurfaceRegistry::class);
        $surfaces->add(SurfaceKeys::PAYMENT_RECIPIENT, SteamRecipientResolver::class, 10);
        $surfaces->add(SurfaceKeys::PAYMENT_RECIPIENT, AccountRecipientResolver::class, 20);
    }
}
