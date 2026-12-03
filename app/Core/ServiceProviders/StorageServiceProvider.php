<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Console\Command\BackupCreateCommand;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\AbstractServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * The s3 disk engages only with the SDK installed; otherwise StorageManager falls back to local and warns.
 */
class StorageServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            StorageManager::class => \DI\factory(
                static fn(Container $c): StorageManager => new StorageManager(
                    (array) config('filesystems'),
                    defined('BASE_PATH') ? BASE_PATH : $c->get('app')->getBasePath() . DIRECTORY_SEPARATOR,
                    $c->has(LoggerInterface::class) ? $c->get(LoggerInterface::class) : null,
                ),
            ),
            'storage' => \DI\get(StorageManager::class),
            PrivateFiles::class => \DI\autowire(),
            PublicFiles::class => \DI\factory(
                static fn(Container $c): PublicFiles => new PublicFiles(
                    $c->get(StorageManager::class),
                    ( defined('BASE_PATH') ? BASE_PATH : $c->get('app')->getBasePath() . DIRECTORY_SEPARATOR )
                    . 'public/',
                ),
            ),
            BackupCreateCommand::class => \DI\factory(
                static fn(Container $c): BackupCreateCommand => new BackupCreateCommand(
                    $c->get(StorageManager::class),
                    defined('BASE_PATH') ? BASE_PATH : $c->get('app')->getBasePath() . DIRECTORY_SEPARATOR,
                ),
            ),
        ]);
    }

    public function boot(Container $container): void
    {
    }
}
