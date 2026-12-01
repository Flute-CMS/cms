<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Providers;

use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRunner;
use Flute\Core\Events\GrantExpiredEvent;
use Flute\Core\Events\GrantExpiringEvent;
use Flute\Core\Modules\Auth\Events\UserLoggedInEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Modules\Auth\Events\UserVerifiedEvent;
use Flute\Core\Modules\Notifications\Listeners\CoreNotificationListener;
use Flute\Core\Modules\Notifications\Services\NotificationService;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Flute\Core\Modules\Payments\Events\PaymentSuccessEvent;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Support\AbstractServiceProvider;

class NotificationServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            NotificationService::class => \DI\autowire(),
            'notification' => \DI\get(NotificationService::class),

            NotificationTemplateService::class => \DI\autowire(),
            'notification_templates' => \DI\get(NotificationTemplateService::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (is_installed()) {
            $container->get(NotificationTemplateService::class)->registerProvider(new CoreNotificationProvider());

            router()->registerAttributeRoutes([cms_path(
                'Notifications/Controllers',
                true,
            )], 'Flute\\Core\\Modules\\Notifications\\Controllers');

            events()->addDeferredListener(UserRegisteredEvent::NAME, [
                CoreNotificationListener::class,
                'onUserRegistered',
            ]);
            events()->addDeferredListener(UserLoggedInEvent::NAME, [CoreNotificationListener::class, 'onUserLoggedIn']);
            events()->addDeferredListener(PaymentSuccessEvent::NAME, [
                CoreNotificationListener::class,
                'onPaymentSuccess',
            ]);
            events()->addDeferredListener(UserVerifiedEvent::NAME, [CoreNotificationListener::class, 'onUserVerified']);
            events()->addDeferredListener(GrantExpiringEvent::NAME, [
                CoreNotificationListener::class,
                'onGrantExpiring',
            ]);
            events()->addDeferredListener(GrantExpiredEvent::NAME, [CoreNotificationListener::class, 'onGrantExpired']);

            $container
                ->get(TaskScheduler::class)
                ->add('core.broadcasts', [BroadcastRunner::class, 'tick'])
                ->label('admin-diagnostics.scheduler.tasks.broadcasts');
        }
    }
}
