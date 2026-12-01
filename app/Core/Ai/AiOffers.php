<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\ModuleEntitlements;
use Flute\Core\Platform\Storage\PlatformInstallationStore;

/** Decides which step a site without a working assistant takes next and where it leads. */
final class AiOffers
{
    public function __construct(
        private readonly PlatformInstallationStore $store,
        private readonly ModuleEntitlements $entitlements,
        private readonly ModuleManager $modules,
    ) {
    }

    public function current(): AiOffer
    {
        $module = $this->module();

        return AiOffer::pick(
            bound: app()->has(AiGateway::class),
            installed: $module !== null,
            withheld: $module->licenceWithheld ?? false,
            connected: $this->store->isActivated(),
            subscribed: $this->entitlements->ai() !== null || $this->entitlements->for('ai')->licensed,
        );
    }

    public function url(AiOffer $offer): string
    {
        // The module, catalogue and key pages answer only the owner.
        if (in_array($offer, [AiOffer::Key, AiOffer::Install, AiOffer::Enable], true) && !user()->can('admin.boss')) {
            return '';
        }

        return match ($offer) {
            AiOffer::Key => (string) url('/admin/platform/connect'),
            AiOffer::Install => (string) url(rtrim('/admin/marketplace/' . rawurlencode(self::product()), '/')),
            AiOffer::Enable => (string) url('/admin/modules'),
            AiOffer::Settings => SettingsPlacement::urlOf('ai'),
            AiOffer::Subscribe => self::subscribeUrl(),
        };
    }

    private function module(): ?ModuleInformation
    {
        $product = self::product();

        return $this->modules
            ->getModules()
            ->first(static fn(ModuleInformation $module): bool => strcasecmp($module->key, $product) === 0);
    }

    private static function product(): string
    {
        $slug = config('platform.ai_product');

        return is_string($slug) ? $slug : '';
    }

    private static function subscribeUrl(): string
    {
        $url = config('ai.subscribe_url');

        return is_string($url) && $url !== ''
            ? $url
            : rtrim((string) config('app.flute_market_url', 'https://flute-cms.com'), '/');
    }
}
