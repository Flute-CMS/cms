<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Packages\Update\Support\UpdateRunner;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\LocalFeed;
use Flute\Core\Update\Runner\PlatformFeed;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Services\UpdateService;
use Throwable;

class UpdateServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            PlatformFeed::class => static fn(Container $container): PlatformFeed => new PlatformFeed(
                \BASE_PATH,
                $container->get(PlatformClient::class),
                new SignedRelease(new ReleaseKeys()),
                static fn(): ?string => $container->get(PlatformInstallationStore::class)->installationToken(),
                logs('platform'),
                // A site pointed at another feed file takes its releases from there only.
                in_array((string) config('app.update_feed_file'), ['', LocalFeed::FILE], true),
            ),
        ]);
    }

    public function boot(Container $container): void
    {
        if (!config('app.cron_mode')) {
            return;
        }

        if (!config('app.auto_update')) {
            return;
        }

        $container
            ->get(TaskScheduler::class)
            ->add('core.auto-update', static function () use ($container): void {
                try {
                    /** @var UpdateService $updateService */
                    $updateService = $container->get(UpdateService::class);
                    $updateService->setChannel(config('app.update_channel', 'stable'));

                    cache()->delete(UpdateListQuery::PLATFORM_CHECK);
                    $results = ( new UpdateRunner() )->applyAvailable(( new UpdateListQuery($updateService) )->all());

                    foreach ($results as $target => $result) {
                        if (!$result['ok']) {
                            logs('cron')->error("Auto-update {$target} failed: " . $result['message']);
                        }
                    }

                    $done = count(array_filter($results, static fn(array $r): bool => $r['ok']));
                    logs('cron')->info('Auto-update finished: ' . $done . '/' . count($results));
                } catch (Throwable $e) {
                    logs('cron')->error('Auto-update job failed: ' . $e->getMessage());
                }
            })
            ->daily()
            ->label('admin-diagnostics.scheduler.tasks.auto_update');
    }
}
