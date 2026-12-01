<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client as GuzzleClient;
use Http\Adapter\Guzzle7\Client as GuzzleAdapter;
use Omnipay\Common\Http\PsrClient;
use ReflectionClass;
use ReflectionMethod;

final class GatewayFactoryConfigTest extends FluteTestCase
{
    public function test_gateway_config_flattens_keys_and_normalizes_test_mode(): void
    {
        $config = $this->normalizeConfig([
            'merchantId' => 'outer',
            'testMode' => 'false',
            'keys' => [
                'merchantId' => 'inner',
                'secretKey' => 'secret',
                'testMode' => 'true',
            ],
        ]);

        self::assertSame(
            [
                'merchantId' => 'inner',
                'testMode' => true,
                'secretKey' => 'secret',
            ],
            $config,
        );
    }

    public function test_malformed_gateway_test_mode_is_not_left_as_truthy_string(): void
    {
        $config = $this->normalizeConfig([
            'testMode' => 'definitely',
            'keys' => 'not-an-array',
        ]);

        self::assertSame(['testMode' => false, 'keys' => 'not-an-array'], $config);
    }

    public function test_gateway_http_client_has_payment_timeout_budget(): void
    {
        $method = new ReflectionMethod(GatewayFactory::class, 'buildHttpClient');
        $method->setAccessible(true);

        $client = $method->invoke(new GatewayFactory());

        self::assertInstanceOf(PsrClient::class, $client);

        $psrClientReflection = new ReflectionClass($client);
        $httpClientProperty = $psrClientReflection->getParentClass()->getProperty('httpClient');
        $httpClient = $httpClientProperty->getValue($client);

        self::assertInstanceOf(GuzzleAdapter::class, $httpClient);

        $adapterReflection = new ReflectionClass($httpClient);
        $guzzleProperty = $adapterReflection->getProperty('guzzle');
        $guzzle = $guzzleProperty->getValue($httpClient);

        self::assertInstanceOf(GuzzleClient::class, $guzzle);
        self::assertSame(3.0, $guzzle->getConfig('connect_timeout'));
        self::assertSame(10.0, $guzzle->getConfig('timeout'));
    }

    private function normalizeConfig(array $config): array
    {
        $method = new ReflectionMethod(GatewayFactory::class, 'normalizeConfig');
        $method->setAccessible(true);

        return $method->invoke(new GatewayFactory(), $config);
    }
}
