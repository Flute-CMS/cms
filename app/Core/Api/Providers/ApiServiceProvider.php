<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Providers;

use DI\Container;
use DI\ContainerBuilder;
use Flute\Core\Api\ApiManager;
use Flute\Core\Api\ApiRegistry;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Auth\TokenAbilityRegistry;
use Flute\Core\Api\Contracts\ResourceInterface;
use Flute\Core\Api\Policy\ApiPolicy;
use Flute\Core\Api\Query\ResourceQuery;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Support\AbstractServiceProvider;

/**
 * Boots the API kernel: the ApiRegistry and the core resources, discovered from app/Core/Api/Resources/{Config,Entity}.
 */
class ApiServiceProvider extends AbstractServiceProvider
{
    private const RESOURCE_DIRS = ['Config', 'Entity'];

    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            ApiRegistry::class => \DI\autowire(ApiRegistry::class),
            ApiPolicy::class => \DI\autowire(ApiPolicy::class),
            ScopeRegistry::class => \DI\autowire(ScopeRegistry::class),
            ResourceQuery::class => \DI\autowire(ResourceQuery::class),
            TokenAbilityRegistry::class => \DI\autowire(TokenAbilityRegistry::class),
            PersonalAccessTokenService::class => \DI\autowire(PersonalAccessTokenService::class),
            ApiManager::class => \DI\autowire(ApiManager::class),
            \Flute\Core\Api\OpenApi\AuthPaths::class => \DI\autowire(\Flute\Core\Api\OpenApi\AuthPaths::class),
            \Flute\Core\Api\OpenApi\OpenApiGenerator::class => \DI\autowire(\Flute\Core\Api\OpenApi\OpenApiGenerator::class),
            \Flute\Core\Api\OAuth\OAuthServer::class => \DI\autowire(\Flute\Core\Api\OAuth\OAuthServer::class),
            \Flute\Core\Webhooks\WebhookService::class => \DI\autowire(\Flute\Core\Webhooks\WebhookService::class),
            \Flute\Core\Webhooks\WebhookEventBridge::class => \DI\autowire(\Flute\Core\Webhooks\WebhookEventBridge::class),
            \Flute\Core\Api\Auth\SocialLoginBridge::class => \DI\autowire(\Flute\Core\Api\Auth\SocialLoginBridge::class),
        ]);
    }

    public function boot(Container $container): void
    {
        /** @var TokenAbilityRegistry $abilities */
        $abilities = $container->get(TokenAbilityRegistry::class);
        foreach (TokenAbilities::CORE as $ability => $title) {
            $abilities->register($ability, $title);
        }

        // OAuth scopes are token abilities, so OAuth tokens pass the same bearer middleware; a plain token asks for them.
        foreach (\Flute\Core\Api\OAuth\OAuthScopes::CATALOGUE as $scope => $title) {
            $abilities->register($scope, $title, implicit: false);
        }

        $abilities->register(
            \Flute\Core\Api\Http\Controllers\WebhookApiController::ABILITY,
            'Manage webhook subscriptions',
        );

        if (function_exists('events')) {
            $bridge = $container->get(\Flute\Core\Webhooks\WebhookEventBridge::class);
            events()->addListener(\Flute\Core\Modules\Auth\Events\UserRegisteredEvent::NAME, [
                $bridge,
                'onUserRegistered',
            ]);
            events()->addListener(\Flute\Core\Events\UserChangedEvent::NAME, [$bridge, 'onUserChanged']);
            events()->addListener(\Flute\Core\Modules\Payments\Events\PaymentSuccessEvent::NAME, [
                $bridge,
                'onPaymentSuccess',
            ]);
            events()->addListener(\Flute\Core\Modules\Payments\Events\PaymentRefundedEvent::NAME, [
                $bridge,
                'onPaymentRefunded',
            ]);
            events()->addListener(\Flute\Core\Modules\Payments\Events\PaymentDisputeOpenedEvent::NAME, [
                $bridge,
                'onPaymentDisputeOpened',
            ]);
            events()->addListener(\Flute\Core\Modules\Payments\Events\PaymentDisputeResolvedEvent::NAME, [
                $bridge,
                'onPaymentDisputeResolved',
            ]);
            events()->addListener(\Flute\Core\Moderation\Events\InboxItemAnnounced::NAME, [
                $bridge,
                'onInboxItemAnnounced',
            ]);
            events()->addListener(\Flute\Core\Discussion\Events\CommentPublished::NAME, [
                $bridge,
                'onCommentPublished',
            ]);
            events()->addListener(\Flute\Core\Players\Events\PlayerLinked::NAME, [$bridge, 'onPlayerLinked']);
            events()->addListener(\Flute\Core\Players\Events\PlayerUnlinked::NAME, [$bridge, 'onPlayerUnlinked']);
            events()->addListener(\Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent::NAME, [
                $bridge,
                'onPurchaseCompleted',
            ]);
            events()->addListener(\Flute\Core\Modules\Payments\Events\PurchaseRefundedEvent::NAME, [
                $bridge,
                'onPurchaseRefunded',
            ]);
        }

        /** @var ApiRegistry $registry */
        $registry = $container->get(ApiRegistry::class);

        foreach ($this->discoverResources() as $resource) {
            $registry->register($resource);
        }
    }

    /** @return list<ResourceInterface> */
    private function discoverResources(): array
    {
        $base = \dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Resources';
        $resources = [];

        foreach (self::RESOURCE_DIRS as $dir) {
            $path = $base . DIRECTORY_SEPARATOR . $dir;

            foreach (glob($path . DIRECTORY_SEPARATOR . '*Resource.php') ?: [] as $file) {
                $class = 'Flute\\Core\\Api\\Resources\\' . $dir . '\\' . basename($file, '.php');

                if (
                    !is_subclass_of($class, ResourceInterface::class)
                    || !( new \ReflectionClass($class) )->isInstantiable()
                ) {
                    continue;
                }

                $resources[] = new $class();
            }
        }

        return $resources;
    }
}
