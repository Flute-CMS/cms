<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

final class GatewayContext
{
    public readonly GatewayHttp $http;

    public readonly GatewayCache $cache;

    public function __construct(
        public readonly string $gatewayId,
        public readonly GatewaySettings $settings,
        public readonly bool $testMode,
        public readonly PaymentUrls $urls,
        ?GatewayHttp $http = null,
    ) {
        // One outbound service per gateway: a provider that is down trips only its own breaker.
        $this->http = $http ?? new GatewayHttp('payments.' . $gatewayId);
        $this->cache = new GatewayCache($gatewayId);
    }
}
