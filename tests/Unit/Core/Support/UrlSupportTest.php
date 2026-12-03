<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\UrlSupport;
use Flute\Tests\Support\FluteTestCase;

final class UrlSupportTest extends FluteTestCase
{
    public function test_get_appends_params_to_url_that_already_has_query_string(): void
    {
        $url = ( new UrlSupport('https://site.test/path?existing=1') )->addParams([
            'page' => 2,
            'enabled' => false,
            'zero' => '0',
        ])->get();

        self::assertSame('https://site.test/path?existing=1&page=2&enabled=0&zero=0', $url);
    }

    public function test_get_does_not_duplicate_separator_after_open_query_string(): void
    {
        self::assertSame(
            'https://site.test/path?page=2',
            ( new UrlSupport('https://site.test/path?') )->addParams(['page' => 2])->get(),
        );
    }
}
