<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Fixtures\AlternatePaymentDriver;
use Flute\Tests\Unit\CoreModules\Payments\Fixtures\TestPaymentDriver;
use InvalidArgumentException;
use stdClass;

final class PaymentDriverFactoryTest extends FluteTestCase
{
    public function test_registering_same_driver_twice_is_idempotent(): void
    {
        $factory = new PaymentDriverFactory();

        $factory->register('test', TestPaymentDriver::class);
        $factory->register('test', TestPaymentDriver::class);

        self::assertTrue($factory->hasDriver('test'));
        self::assertSame(['test' => TestPaymentDriver::class], $factory->getDrivers());
        self::assertInstanceOf(TestPaymentDriver::class, $factory->make('test'));
    }

    public function test_duplicate_driver_key_with_different_class_is_rejected(): void
    {
        $factory = new PaymentDriverFactory();
        $factory->register('test', TestPaymentDriver::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Driver [test] already registered.');

        $factory->register('test', AlternatePaymentDriver::class);
    }

    public function test_unknown_driver_key_is_rejected(): void
    {
        $factory = new PaymentDriverFactory();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Payment driver [missing] not found.');

        $factory->make('missing');
    }

    public function test_non_driver_class_is_rejected(): void
    {
        $factory = new PaymentDriverFactory();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Driver class must implement PaymentDriverInterface.');

        $factory->register('bad', stdClass::class);
    }
}
