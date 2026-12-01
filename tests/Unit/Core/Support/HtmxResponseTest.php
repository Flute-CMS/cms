<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\Htmx\Response\HtmxClientRedirectResponse;
use Flute\Core\Support\Htmx\Response\HtmxClientRefreshResponse;
use Flute\Core\Support\Htmx\Response\HtmxResponse;
use Flute\Core\Support\Htmx\Response\HtmxStopPollingResponse;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class HtmxResponseTest extends FluteTestCase
{
    public function test_htmx_headers_are_serialized_for_client_contract(): void
    {
        $response = (new HtmxResponse())
            ->setLocation('/admin/users', ['target' => '#modal'])
            ->setPushUrl('/admin/users?page=2')
            ->setReplaceUrl('/admin/users/7')
            ->setReswap('outerHTML')
            ->setRetarget('#content')
            ->setTriggers(['saved' => ['id' => 7]])
            ->setAfterSettleTriggers('settled')
            ->setAfterSwapTriggers(['reload-list']);

        self::assertJsonStringEqualsJsonString(
            '{"path":"/admin/users","target":"#modal"}',
            $response->headers->get(HtmxResponse::HX_LOCATION),
        );
        self::assertSame('/admin/users?page=2', $response->headers->get(HtmxResponse::HX_PUSH_URL));
        self::assertSame('/admin/users/7', $response->headers->get(HtmxResponse::HX_REPLACE_URL));
        self::assertSame('outerHTML', $response->headers->get(HtmxResponse::HX_RESWAP));
        self::assertSame('#content', $response->headers->get(HtmxResponse::HX_RETARGET));
        self::assertJsonStringEqualsJsonString('{"saved":{"id":7}}', $response->headers->get(HtmxResponse::HX_TRIGGER));
        self::assertSame('settled', $response->headers->get(HtmxResponse::HX_TRIGGER_AFTER_SETTLE));
        self::assertJsonStringEqualsJsonString(
            '["reload-list"]',
            $response->headers->get(HtmxResponse::HX_TRIGGER_AFTER_SWAP),
        );
    }

    public function test_empty_triggers_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Trigger value MUST be an non-empty string or array');

        ( new HtmxResponse() )->setTriggers([]);
    }

    public function test_specialized_htmx_responses_set_expected_status_and_headers(): void
    {
        $redirect = new HtmxClientRedirectResponse('/login');
        $refresh = new HtmxClientRefreshResponse();
        $stopPolling = new HtmxStopPollingResponse();

        self::assertSame(200, $redirect->getStatusCode());
        self::assertSame('/login', $redirect->headers->get(HtmxClientRedirectResponse::HX_REDIRECT));
        self::assertSame('true', $refresh->headers->get(HtmxClientRefreshResponse::HX_REFRESH));
        self::assertSame(286, $stopPolling->getStatusCode());
    }
}
