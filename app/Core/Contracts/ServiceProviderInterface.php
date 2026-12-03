<?php

declare(strict_types = 1);

namespace Flute\Core\Contracts;

use Flute\Core\App;

interface ServiceProviderInterface
{
    public function register(\DI\ContainerBuilder $containerBuilder): void;

    public function boot(\DI\Container $container): void;

    public function setApp(App $app): void;

    public function getEventListeners(): array;

    /**
     * Request contexts where this provider may boot: always, front, admin, api, cli.
     *
     * @return list<string>
     */
    public function contexts(): array;
}
