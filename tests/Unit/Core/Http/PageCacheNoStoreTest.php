<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http;

use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

/** A shared Studio draft answers `no-store`: it must never land in the anonymous page cache. */
final class PageCacheNoStoreTest extends FluteTestCase
{
    public function test_a_no_store_response_is_never_cached_and_a_plain_one_is(): void
    {
        $store = new PageCacheStore();
        $request = FluteRequest::create('/');
        $body = str_repeat('<p>draft</p>', 20);

        $draft = new Response($body, 200, ['Cache-Control' => 'no-store, no-cache, must-revalidate']);
        $live = new Response($body, 200);

        self::assertFalse($store->shouldStore($request, $draft));
        self::assertTrue($store->shouldStore($request, $live));
    }
}
