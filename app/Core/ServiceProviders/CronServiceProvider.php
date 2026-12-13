<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DateTimeImmutable;
use DI\Container;
use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Cache\CacheMaintenance;
use Flute\Core\Modules\Notifications\Telegram\TelegramUpdates;
use Flute\Core\Modules\Payments\Gateway\StatusPoller;
use Flute\Core\Modules\Payments\Services\PaymentsCleaner;
use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;
use Flute\Core\Platform\Services\PlatformSyncService;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Queue\OutboxService;
use Flute\Core\Queue\QueueService;
use Flute\Core\Scheduler\Legacy\LegacyScheduler;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Services\GrantService;
use Flute\Core\Services\RetentionCleanupService;
use Flute\Core\Stakes\Stakes;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Update\Runner\PlatformFeed;

class CronServiceProvider extends AbstractServiceProvider
{
    private const L = 'admin-diagnostics.scheduler.tasks.';

    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            TaskScheduler::class => \DI\autowire(TaskScheduler::class),
            LegacyScheduler::class => \DI\autowire(LegacyScheduler::class),
            'GO\Scheduler' => \DI\get(LegacyScheduler::class),
        ]);

        // Eager, not on autoload: a parameter typed `GO\Scheduler` never triggers the autoloader.
        if (!class_exists('GO\Scheduler')) {
            class_alias(LegacyScheduler::class, 'GO\Scheduler');
        }
    }

    /**
     * Core's own recurring work. Modules register the same way from their provider's boot().
     */
    public function boot(Container $container): void
    {
        if (!function_exists('is_installed') || !is_installed()) {
            return;
        }

        $tasks = $container->get(TaskScheduler::class);

        $tasks->add('core.outbox', [OutboxService::class, 'relayBatch'])->label(self::L . 'outbox');
        $tasks->add('core.retention', [RetentionCleanupService::class, 'runIfDue'])->label(self::L . 'retention');
        // Shares the once-a-day marker with the post-response hook in App::run(),
        // so installs without cron still get GC; whichever fires first does it.
        $tasks->add('core.cache-gc', static function (): void {
            $driver = cache();
            if (CacheMaintenance::runIfDue(20000) !== null && $driver instanceof AbstractCacheDriver) {
                $driver->prune(3600);
            }
        })->label(self::L . 'cache_gc');
        // Safety-net drain for installs without a supervised `queue:work`.
        $tasks->add('core.queue', [QueueService::class, 'drainBatch'])->label(self::L . 'queue');
        $tasks->add('core.grants', [GrantService::class, 'processExpiries'])->label(self::L . 'grants');
        // Long-polls for most of the minute, so it must not hold the other tasks back.
        $tasks
            ->add('core.telegram-updates', [TelegramUpdates::class, 'poll'])
            ->last()
            ->label(self::L . 'telegram_updates');
        // Flute Connect: requeue commands a companion claimed but never confirmed.
        $tasks->add('core.command-reaper', static fn() => app(CommandDeliveryQueue::class)->sweepStale(ElapsedTime::shift(
            new DateTimeImmutable(),
            -300,
        )))->label(self::L . 'command_reaper');
        // Sessions of game servers that stopped sending heartbeats.
        $tasks
            ->add('core.presence', [PlayerPresence::class, 'closeStale'])
            ->everyMinutes(5)
            ->label(self::L . 'presence');
        $tasks->add('core.platform-sync', static function (): void {
            app(PlatformSyncService::class)->syncIfDue();
            app(PlatformFeed::class)->refresh((string) config('app.update_channel', 'stable'), PlatformFeed::CRON_AGE);
        })->label(self::L . 'platform_sync');
        $tasks
            ->add('core.i18n-sync', [CommunityTranslationSync::class, 'run'])
            ->cron('0 */6 * * *')
            ->label(self::L . 'i18n_sync');
        $tasks
            ->add('payments.expire', [PaymentsCleaner::class, 'run'])
            ->everyMinutes(10)
            ->label(self::L . 'payments_expire');
        // Due every minute; StatusPoller spaces the questions about one invoice itself.
        $tasks->add('payments.poll', [StatusPoller::class, 'run'])->label(self::L . 'payments_poll');
        $tasks
            ->add('core.stakes', [Stakes::class, 'expireDue'])
            ->everyMinutes(5)
            ->label(self::L . 'stakes');
    }
}
