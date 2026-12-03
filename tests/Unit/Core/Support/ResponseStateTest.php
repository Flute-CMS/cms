<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\Template;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Support\Fixtures\TestableResponse;

final class ResponseStateTest extends FluteTestCase
{
    protected function tearDown(): void
    {
        TestableResponse::$request = null;
    }

    public function test_make_keeps_fluent_headers_on_current_response_only(): void
    {
        TestableResponse::$request = FluteRequest::create('/first', 'GET');
        $responseFactory = new TestableResponse($this->createStub(Template::class));

        $first = $responseFactory->header('X-Trace', 'first')->make('one', 201, ['X-Request' => 'a']);
        $second = $responseFactory->make('two');

        self::assertSame('one', $first->getContent());
        self::assertSame(201, $first->getStatusCode());
        self::assertSame('first', $first->headers->get('X-Trace'));
        self::assertSame('a', $first->headers->get('X-Request'));

        self::assertSame('two', $second->getContent());
        self::assertSame(200, $second->getStatusCode());
        self::assertFalse($second->headers->has('X-Trace'));
        self::assertFalse($second->headers->has('X-Request'));
    }

    public function test_head_request_drops_body_without_poisoning_next_get_response(): void
    {
        TestableResponse::$request = FluteRequest::create('/head', 'HEAD');
        $responseFactory = new TestableResponse($this->createStub(Template::class));

        $head = $responseFactory->make('hidden');

        TestableResponse::$request = FluteRequest::create('/get', 'GET');
        $get = $responseFactory->make('visible');

        self::assertSame('', $head->getContent());
        self::assertSame('visible', $get->getContent());
    }
}
