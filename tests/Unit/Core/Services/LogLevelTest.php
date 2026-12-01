<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\LoggerService;
use Flute\Tests\Support\FluteTestCase;
use Monolog\Handler\WhatFailureGroupHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Component\Filesystem\Filesystem;

final class LogLevelTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-log-level-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->dir);
    }

    public function test_the_chatty_channels_drop_debug_lines_outside_debug_mode(): void
    {
        $service = new LoggerService($this->config(Level::Debug));

        foreach (['flute', 'cron'] as $channel) {
            self::assertFalse($this->writes($service, $channel, Level::Debug), $channel);
            self::assertTrue($this->writes($service, $channel, Level::Info), $channel);
        }
        self::assertFalse($this->writes($service, 'security', Level::Info), 'a stricter channel keeps its level');
    }

    public function test_debug_mode_keeps_their_debug_lines(): void
    {
        $service = new LoggerService($this->config(Level::Info), debug: true);

        self::assertTrue($this->writes($service, 'flute', Level::Debug));
        self::assertTrue($this->writes($service, 'cron', Level::Debug));
    }

    /** @return array<string, array{path: string, level: int}> */
    private function config(Level $flute): array
    {
        return [
            'flute' => ['path' => $this->dir . '/flute.log', 'level' => $flute->value],
            'security' => ['path' => $this->dir . '/security.log', 'level' => Level::Warning->value],
        ];
    }

    private function writes(LoggerService $service, string $channel, Level $level): bool
    {
        $handler = $service->getLogger($channel)->getHandlers()[0];
        self::assertInstanceOf(WhatFailureGroupHandler::class, $handler);

        return $handler->isHandling(new LogRecord(new \DateTimeImmutable(), $channel, $level, 'probe'));
    }
}
