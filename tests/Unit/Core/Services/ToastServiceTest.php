<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\SessionService;
use Flute\Core\Services\ToastService;
use Flute\Core\Toast\ToastType;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;

final class ToastServiceTest extends FluteTestCase
{
    protected function setUp(): void
    {
        SessionServiceTestRuntime::reset();
    }

    protected function tearDown(): void
    {
        SessionServiceTestRuntime::reset();
    }

    public function test_builder_pushes_configured_toast_and_service_clears_after_read(): void
    {
        $stored = [];
        $session = $this->createMock(SessionService::class);
        $session->method('isStarted')->willReturn(true);
        $session
            ->method('get')
            ->willReturnCallback(static function (string $key, mixed $default = null) use (&$stored): mixed {
                return $stored[$key] ?? $default;
            });
        $session
            ->method('set')
            ->willReturnCallback(static function (string $key, mixed $value) use (&$stored): void {
                $stored[$key] = $value;
            });
        $session
            ->method('remove')
            ->willReturnCallback(static function (string $key) use (&$stored): mixed {
                $old = $stored[$key] ?? null;
                unset($stored[$key]);

                return $old;
            });
        $service = new ToastService($session);

        $service
            ->toast()
            ->success('Saved')
            ->withDuration(3000)
            ->dismissible(false)
            ->withPosition('right', 'bottom')
            ->withRipple()
            ->withIcon('check')
            ->withClassName('toast-success')
            ->on('click', 'openDetails')
            ->push();

        $toasts = $service->getToasts();

        self::assertCount(1, $toasts);
        self::assertSame(
            [
                'type' => ToastType::SUCCESS->value,
                'message' => 'Saved',
                'duration' => 3000,
                'dismissible' => false,
                'position' => ['x' => 'right', 'y' => 'bottom'],
                'ripple' => true,
                'icon' => 'check',
                'className' => 'toast-success',
                'events' => ['click' => 'openDetails'],
            ],
            $toasts[0]->jsonSerialize(),
        );
        self::assertSame([], $service->getToasts());
    }

    public function test_unstarted_session_without_cookie_is_not_read(): void
    {
        $session = $this->createMock(SessionService::class);
        $session->method('isStarted')->willReturn(false);
        $session->expects($this->never())->method('get');
        $session->expects($this->never())->method('remove');

        self::assertSame([], ( new ToastService($session) )->getToasts());
    }
}
