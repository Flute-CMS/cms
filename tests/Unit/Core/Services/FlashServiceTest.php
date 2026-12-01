<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\FlashService;
use Flute\Core\Services\SessionService;
use Flute\Core\Services\ToastService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;

final class FlashServiceTest extends FluteTestCase
{
    protected function setUp(): void
    {
        SessionServiceTestRuntime::reset();
    }

    protected function tearDown(): void
    {
        SessionServiceTestRuntime::reset();
    }

    public function test_flash_service_writes_reads_and_clears_flash_bag(): void
    {
        $bag = new FlashBag();
        $session = $this->createMock(SessionService::class);
        $session->method('isStarted')->willReturn(true);
        $session->method('getFlashBag')->willReturn($bag);

        $flash = new FlashService($session, $this->createMock(ToastService::class));
        $flash->success('Saved')->error('Broken')->warning('Careful')->info('FYI');

        self::assertTrue($flash->has(FlashService::SUCCESS_TYPE));
        self::assertSame(['success', 'error', 'warning', 'info'], $flash->keys());
        self::assertSame(['Saved'], $flash->peek(FlashService::SUCCESS_TYPE));
        self::assertSame(['Broken'], $flash->get(FlashService::ERROR_TYPE));
        self::assertFalse($flash->has(FlashService::ERROR_TYPE));
        self::assertSame(
            [
                FlashService::SUCCESS_TYPE => ['Saved'],
                FlashService::WARNING_TYPE => ['Careful'],
                FlashService::INFO_TYPE => ['FYI'],
            ],
            $flash->all(),
        );
        self::assertSame([], $flash->peekAll());
    }

    public function test_flash_read_does_not_start_or_touch_unstarted_session_without_cookie(): void
    {
        SessionServiceTestRuntime::$request = FluteRequest::create('https://cms.test', 'GET');
        $session = $this->createMock(SessionService::class);
        $session->method('isStarted')->willReturn(false);
        $session->expects($this->never())->method('getFlashBag');

        $flash = new FlashService($session, $this->createMock(ToastService::class));

        self::assertSame([], $flash->peekAll());
        self::assertSame([], $flash->all());
        self::assertFalse($flash->has('error'));
        self::assertSame(['fallback'], $flash->get('error', ['fallback']));
    }

    public function test_duplicate_flash_keys_are_appended_until_set_replaces_the_bucket(): void
    {
        $bag = new FlashBag();
        $session = $this->createMock(SessionService::class);
        $session->method('isStarted')->willReturn(true);
        $session->method('getFlashBag')->willReturn($bag);

        $flash = new FlashService($session, $this->createMock(ToastService::class));
        $flash->add('notice', 'first');
        $flash->add('notice', 'second');

        self::assertSame(['first', 'second'], $flash->peek('notice'));

        $flash->set('notice', ['replacement']);

        self::assertSame(['replacement'], $flash->get('notice'));
        self::assertSame([], $flash->get('notice'));
    }
}
