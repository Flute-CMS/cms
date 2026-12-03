<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Services\SessionService;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;

class SessionServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SessionService::class => \DI\autowire(),
            SessionInterface::class => \DI\get(SessionService::class),
            'session' => \DI\get(SessionService::class),
            CsrfTokenManagerInterface::class => \DI\create(CsrfTokenManager::class)
                ->constructor(\DI\get(UriSafeTokenGenerator::class), \DI\get(SessionTokenStorage::class)),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (!is_cli()) {
            $request = $container->get(FluteRequest::class);

            // Factory, not an instance: resolving SessionService here builds it during
            // boot, and under FrankenPHP workers that boot-time object outlives the
            // request it was made for, so a later request ends up with two live session
            // storages and the second one dies with "already started by PHP".
            if (!$request->hasSession()) {
                $request->setSessionFactory(static fn() => $container->get(SessionInterface::class));
            }

            $requestStack = $container->get(RequestStack::class);
            if ($requestStack->getCurrentRequest() !== $request) {
                $requestStack->push($request);
            }
        }
    }
}
