<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Providers;

use DI\Container;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Localization\CommunityTranslations;
use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Support\AbstractServiceProvider;

class TranslationServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            TranslationService::class => \DI\autowire(),
            CommunityTranslationSync::class => \DI\factory(
                static fn(): CommunityTranslationSync => new CommunityTranslationSync(OutboundHttp::client('platform', [
                    'http_errors' => false,
                ]), new CommunityTranslations()),
            ),
            'translation' => \DI\factory(static fn(TranslationService $service) => $service->getTranslator()),
            'getLocale' => \DI\factory(static fn(TranslationService $service) => $service->getLocale()),
        ]);
    }

    public function boot(Container $container): void
    {
        if ($this->shouldEagerLoadTranslator()) {
            $container->get(TranslationService::class);
        }

        router()->registerAttributeRoutes([cms_path(
            'Translation/Controllers',
            true,
        )], 'Flute\\Core\\Modules\\Translation\\Controllers');
    }

    /**
     * `?lang=` is applied when the router is built, which a worker does once, before any request.
     * There the translator is rebuilt for each request, so each request applies its own switch here.
     */
    public function bootRequest(Container $container): void
    {
        if (defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $container->get(TranslationService::class)->applyRequestedLangSwitch();
        }
    }

    private function shouldEagerLoadTranslator(): bool
    {
        if (!is_cli()) {
            return true;
        }

        $command = (string) ( $_SERVER['argv'][1] ?? '' );

        return !in_array($command, ['route:list', 'cache:clear', 'cache:warmup', 'cache:prune'], true);
    }
}
