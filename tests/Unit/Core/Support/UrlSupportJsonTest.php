<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\UrlSupport;
use PHPUnit\Framework\TestCase;

final class UrlSupportJsonTest extends TestCase
{
    public function test_an_absolute_url_encodes_as_its_text(): void
    {
        $url = new UrlSupport('https://example.test/reset');

        self::assertSame('{"url":"https:\/\/example.test\/reset"}', json_encode(['url' => $url]));
    }
}
