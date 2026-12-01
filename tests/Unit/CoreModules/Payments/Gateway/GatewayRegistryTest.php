<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Surfaces\Attributes\PaymentGatewayDriver;
use Flute\Core\Surfaces\Attributes\Surface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Fixtures\TestPaymentDriver;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\BlankAdapterDriver;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\ManyDrivers\Gateways\Demo\NestedGateway;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\OtherNativeGateway;
use LogicException;
use ReflectionClass;
use stdClass;

require_once __DIR__ . '/Fixtures/helpers.php';

final class GatewayRegistryTest extends FluteTestCase
{
    public function test_attribute_binds_a_driver_to_the_payment_gateway_surface(): void
    {
        $attributes = ( new ReflectionClass(FakeNativeGateway::class) )->getAttributes(
            Surface::class,
            \ReflectionAttribute::IS_INSTANCEOF,
        );

        self::assertCount(1, $attributes);
        self::assertInstanceOf(PaymentGatewayDriver::class, $attributes[0]->newInstance());
        self::assertSame(SurfaceKeys::PAYMENT_GATEWAY, $attributes[0]->newInstance()->key());
        self::assertContains(SurfaceKeys::PAYMENT_GATEWAY, SurfaceKeys::all());
    }

    public function test_native_driver_is_found_by_its_definition_id(): void
    {
        $registry = $this->registry([FakeNativeGateway::class]);

        self::assertInstanceOf(FakeNativeGateway::class, $registry->native('FakeNative'));
        self::assertSame('FakeNative', $registry->definition('FakeNative')?->id);
        self::assertTrue($registry->has('FakeNative'));
        self::assertNull($registry->native('fakenative'), 'ids are case-sensitive, like PaymentGateway.adapter');
        self::assertNull($registry->native('Unknown'));
        self::assertFalse($registry->has('Unknown'));
    }

    public function test_driver_registered_after_the_first_lookup_is_seen(): void
    {
        $surfaces = new SurfaceRegistry();
        $registry = new GatewayRegistry($surfaces, new PaymentDriverFactory());

        self::assertNull($registry->native('FakeNative'));

        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, FakeNativeGateway::class);

        self::assertNotNull($registry->native('FakeNative'));
    }

    public function test_legacy_driver_is_known_by_key_and_adapter_but_is_not_native(): void
    {
        $legacy = new PaymentDriverFactory();
        $legacy->register('test', TestPaymentDriver::class);
        $registry = $this->registry([FakeNativeGateway::class], $legacy);

        self::assertNull($registry->native('Test_Adapter'));
        self::assertNull($registry->definition('Test_Adapter'));
        self::assertTrue($registry->has('Test_Adapter'));
        self::assertTrue($registry->has('test'));
        self::assertEqualsCanonicalizing(['FakeNative', 'test', 'Test_Adapter'], $registry->ids());
    }

    public function test_two_native_drivers_with_one_id_conflict(): void
    {
        $registry = $this->registry([FakeNativeGateway::class, OtherNativeGateway::class]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('[FakeNative] is registered by two drivers');

        $registry->native('FakeNative');
    }

    public function test_native_id_taken_by_a_legacy_adapter_conflicts(): void
    {
        $legacy = new PaymentDriverFactory();
        $legacy->register('anything', TestPaymentDriver::class);

        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make('Test_Adapter');

        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $driver);
        $registry = new GatewayRegistry($surfaces, $legacy);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('both a legacy and a new driver');

        $registry->native('Test_Adapter');
    }

    public function test_a_conflict_on_one_id_leaves_other_gateways_working(): void
    {
        $other = new FakeNativeGateway();
        $other->definition = GatewayDefinition::make('Healthy');

        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, FakeNativeGateway::class);
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, OtherNativeGateway::class);
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $other);

        self::assertSame($other, ( new GatewayRegistry($surfaces, new PaymentDriverFactory()) )->native('Healthy'));
    }

    public function test_a_provider_that_is_not_a_gateway_driver_is_ignored(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new stdClass());

        self::assertSame([], ( new GatewayRegistry($surfaces, new PaymentDriverFactory()) )->ids());
    }

    public function test_context_flattens_keys_and_leaves_the_gateway_row_untouched(): void
    {
        $gateway = new PaymentGateway();
        $gateway->adapter = 'FakeNative';
        $gateway->additional = '{"purse":"p1","keys":{"secret":"s1"},"testMode":"true","limit":"15"}';

        $context = $this->registry([FakeNativeGateway::class])->context($gateway);

        self::assertSame('FakeNative', $context->gatewayId);
        self::assertSame('p1', $context->settings->string('purse'));
        self::assertSame('s1', $context->settings->string('secret'));
        self::assertSame(15, $context->settings->int('limit'));
        self::assertTrue($context->settings->bool('testMode'));
        self::assertTrue($context->settings->has('purse'));
        self::assertFalse($context->settings->has('missing'));
        self::assertSame('', $context->settings->string('missing'));
        self::assertTrue($context->testMode);
        self::assertSame('{"purse":"p1","keys":{"secret":"s1"},"testMode":"true","limit":"15"}', $gateway->additional);
    }

    public function test_legacy_driver_keeps_its_saved_webhook_address(): void
    {
        $legacy = new PaymentDriverFactory();
        $legacy->register('test', TestPaymentDriver::class);
        $registry = $this->registry([FakeNativeGateway::class], $legacy);

        self::assertSame('https://site.test/api/payments/FakeNative/webhook', $registry->webhookUrl('FakeNative'));
        self::assertSame('https://site.test/api/lk/handle/Test_Adapter', $registry->webhookUrl('Test_Adapter'));
        self::assertSame('https://site.test/api/lk/handle/Unknown', $registry->webhookUrl('Unknown'));
    }

    public function test_a_driver_path_is_read_from_the_module_root_wherever_the_driver_sits(): void
    {
        $file = new \ReflectionMethod(GatewayRegistry::class, 'moduleFile');
        $fixtures = __DIR__ . '/Fixtures';

        self::assertSame($fixtures . '/ManyDrivers/Gateways/Demo/demo.svg', $file->invoke(
            null,
            new NestedGateway(),
            'Gateways/Demo/demo.svg',
        ));
        self::assertFileExists($file->invoke(null, new NestedGateway(), 'Gateways/Demo/demo.svg'));
        // No module.json above: the driver's parent folder is the module, as in <module>/Surfaces/.
        self::assertSame(dirname($fixtures) . '/logo.svg', $file->invoke(null, new FakeNativeGateway(), 'logo.svg'));
    }

    public function test_ids_are_a_list_without_repeats(): void
    {
        $legacy = new PaymentDriverFactory();
        $legacy->register('FakeNative', TestPaymentDriver::class);
        $legacy->register('Test_Adapter', TestPaymentDriver::class);

        self::assertSame(['FakeNative', 'Test_Adapter'], $this->registry([FakeNativeGateway::class], $legacy)->ids());
    }

    public function test_a_legacy_driver_without_an_adapter_name_adds_no_empty_id(): void
    {
        $legacy = new PaymentDriverFactory();
        $legacy->register('blank', BlankAdapterDriver::class);

        self::assertSame(['blank'], $this->registry([], $legacy)->ids());
    }

    public function test_numeric_ids_stay_strings(): void
    {
        $native = new FakeNativeGateway();
        $native->definition = GatewayDefinition::make('123');
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $native);
        $legacy = new PaymentDriverFactory();
        $legacy->register('7', TestPaymentDriver::class);
        $registry = new GatewayRegistry($surfaces, $legacy);

        self::assertSame(['123'], $registry->nativeIds());
        self::assertTrue($registry->has('123'));
        self::assertTrue($registry->has('7'));
        self::assertTrue($registry->has('Test_Adapter'));
    }

    public function test_a_gateway_that_ships_roots_is_verified_against_them(): void
    {
        $driver = new FakeNativeGateway();
        $driver->definition = GatewayDefinition::make('FakeNative')->trustedRoots('Fixtures/roots.pem');
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $driver);
        $gateway = new PaymentGateway();
        $gateway->adapter = 'FakeNative';

        $http = ( new GatewayRegistry($surfaces, new PaymentDriverFactory()) )->context($gateway)->http;
        $bundle = $this->caBundle($http);

        self::assertSame('payments.FakeNative', ( new \ReflectionProperty($http, 'service') )->getValue($http));
        self::assertNotNull($bundle);
        self::assertStringContainsString('GATEWAY-ROOT-FIXTURE', (string) file_get_contents($bundle));
        unlink($bundle);
    }

    public function test_a_gateway_without_roots_or_a_native_driver_uses_the_system_set(): void
    {
        $legacy = new PaymentDriverFactory();
        $legacy->register('test', TestPaymentDriver::class);
        $registry = $this->registry([FakeNativeGateway::class], $legacy);

        foreach (['FakeNative', 'Test_Adapter'] as $adapter) {
            $gateway = new PaymentGateway();
            $gateway->adapter = $adapter;
            $context = $registry->context($gateway);

            self::assertNull($this->caBundle($context->http), $adapter);
            self::assertFalse($context->testMode, 'no testMode key: a live payment');
        }
    }

    private function caBundle(\Flute\Core\Modules\Payments\Gateway\GatewayHttp $http): ?string
    {
        $value = ( new \ReflectionProperty($http, 'caBundle') )->getValue($http);

        return is_string($value) ? $value : null;
    }

    /** @param list<class-string> $drivers */
    private function registry(array $drivers, ?PaymentDriverFactory $legacy = null): GatewayRegistry
    {
        $surfaces = new SurfaceRegistry();
        foreach ($drivers as $driver) {
            $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $driver);
        }

        return new GatewayRegistry($surfaces, $legacy ?? new PaymentDriverFactory());
    }
}
