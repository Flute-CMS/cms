<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http;

use DI\Container;
use Flute\Core\ServiceProviders\RequestServiceProvider;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\HttpFoundation\Request;

final class WorkerTrustedProxyTest extends FluteTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_worker_trusts_the_local_hop_of_each_request_not_of_its_boot(): void
    {
        define('FLUTE_WORKER', true);
        $provider = new RequestServiceProvider();

        $_SERVER['REMOTE_ADDR'] = '10.0.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.9';
        $provider->bootRequest(new Container());

        self::assertSame('203.0.113.9', Request::createFromGlobals()->getClientIp());
    }
}
