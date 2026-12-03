<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\Htmx\HtmxRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\HeaderBag;

final class HtmxRequestTest extends FluteTestCase
{
    public function test_htmx_request_reads_standard_headers_and_boolean_flags(): void
    {
        $request = new HtmxRequest(new HeaderBag([
            HtmxRequest::HX_REQUEST => 'true',
            HtmxRequest::HX_BOOSTED => '1',
            HtmxRequest::HX_HISTORY_RESTORE_REQUEST => 'false',
            HtmxRequest::HX_PRELOADED => 'true',
            HtmxRequest::HX_CURRENT_URL => 'https://site.test/users',
            HtmxRequest::HX_PROMPT => 'confirm',
            HtmxRequest::HX_TARGET => 'main',
            HtmxRequest::HX_TRIGGER => 'save-btn',
            HtmxRequest::HX_TRIGGER_NAME => 'save',
        ]));

        self::assertTrue($request->isHtmxRequest());
        self::assertTrue($request->isBoosted());
        self::assertFalse($request->isHistoryRestoreRequest());
        self::assertTrue($request->isPrefetch());
        self::assertTrue($request->omitsLayoutShell());
        self::assertSame('https://site.test/users', $request->getCurrentUrl());
        self::assertSame('confirm', $request->getPromptResponse());
        self::assertSame('main', $request->getTarget());
        self::assertSame('save-btn', $request->getTriggerId());
        self::assertSame('save', $request->getTriggerName());
    }

    public function test_the_browsers_own_prefetch_is_a_prefetch(): void
    {
        self::assertTrue(( new HtmxRequest(new HeaderBag(['Sec-Purpose' => 'prefetch'])) )->isPrefetch());
        self::assertTrue(
            ( new HtmxRequest(new HeaderBag(['Sec-Purpose' => 'prefetch;anonymous-client-ip'])) )->isPrefetch(),
        );
    }

    public function test_non_htmx_request_keeps_layout_shell_and_prefetch_false(): void
    {
        $request = new HtmxRequest(new HeaderBag());

        self::assertFalse($request->isHtmxRequest());
        self::assertFalse($request->isBoosted());
        self::assertFalse($request->isPrefetch());
        self::assertFalse($request->omitsLayoutShell());
    }
}
