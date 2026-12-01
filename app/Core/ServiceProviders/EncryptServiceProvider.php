<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Services\EncryptService;
use Flute\Core\Support\AbstractServiceProvider;

class EncryptServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            EncryptService::class => \DI\factory(
                static fn(\DI\Container $container) => new EncryptService(
                    base64_decode((string) $container->get('app.key')),
                    'aes-256-cbc',
                    array_values(array_map(
                        static fn(mixed $old): string => base64_decode((string) $old),
                        (array) config('app.previous_keys', []),
                    )),
                ),
            ),
            'encrypt' => \DI\get(EncryptService::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
    }
}
