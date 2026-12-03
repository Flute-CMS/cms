<?php

declare(strict_types = 1);

/**
 * Ordered collectors: left to right, then top to bottom in the /_profiler sidebar.
 *
 * @return array<int,class-string<\Flute\Core\Debug\Profiler\Contracts\DataCollectorInterface>>
 */

use Flute\Core\Debug\Profiler\Collector\CacheCollector;
use Flute\Core\Debug\Profiler\Collector\ConfigCollector;
use Flute\Core\Debug\Profiler\Collector\DatabaseCollector;
use Flute\Core\Debug\Profiler\Collector\DumpCollector;
use Flute\Core\Debug\Profiler\Collector\EventsCollector;
use Flute\Core\Debug\Profiler\Collector\ExceptionCollector;
use Flute\Core\Debug\Profiler\Collector\LogsCollector;
use Flute\Core\Debug\Profiler\Collector\MailerCollector;
use Flute\Core\Debug\Profiler\Collector\MemoryCollector;
use Flute\Core\Debug\Profiler\Collector\RequestCollector;
use Flute\Core\Debug\Profiler\Collector\RoutingCollector;
use Flute\Core\Debug\Profiler\Collector\SecurityCollector;
use Flute\Core\Debug\Profiler\Collector\StackCollector;
use Flute\Core\Debug\Profiler\Collector\TimeCollector;
use Flute\Core\Debug\Profiler\Collector\TranslationCollector;
use Flute\Core\Debug\Profiler\Collector\ViewsCollector;

return [
    RequestCollector::class,
    TimeCollector::class,
    MemoryCollector::class,
    RoutingCollector::class,
    DatabaseCollector::class,
    StackCollector::class,
    ExceptionCollector::class,
    LogsCollector::class,
    EventsCollector::class,
    SecurityCollector::class,
    CacheCollector::class,
    TranslationCollector::class,
    ViewsCollector::class,
    MailerCollector::class,
    DumpCollector::class,
    ConfigCollector::class,
];
