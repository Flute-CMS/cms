<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Profiler;

use Flute\Core\Debug\Profiler\Collector\TimeCollector;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class TimeCollectorTest extends FluteTestCase
{
    public function test_a_worker_request_is_timed_from_its_own_start_as_one_phase(): void
    {
        $server = $_SERVER;
        $_SERVER['FLUTE_REQUEST_START'] = microtime(true) - 0.05;
        $collector = new TimeCollector();

        try {
            $collector->collect(new Request(), new Response());
        } finally {
            $_SERVER = $server;
        }

        $data = $collector->getData();
        self::assertGreaterThanOrEqual(50.0, $data['total']);
        self::assertLessThan(5000.0, $data['total']);
        self::assertSame(['Request'], array_keys($data['phases']));
    }
}
