<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Services\FileSystemService;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\FileUploader;
use Symfony\Component\Finder\Finder;

class FileSystemServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            FileSystemService::class => \DI\autowire(FileSystemService::class),
            Finder::class => \DI\autowire(),
            'files' => \DI\get(FileSystemService::class),
            // Explicitly inject the optional StorageManager so uploads route
            // through the Storage abstraction (zero-config skips nullable params).
            FileUploader::class => \DI\autowire(FileUploader::class)
                ->constructorParameter('storage', \DI\get(StorageManager::class)),
        ]);
    }

    public function boot(Container $container): void
    {
        $container->get(FileSystemService::class)->importHelpers();
    }
}
