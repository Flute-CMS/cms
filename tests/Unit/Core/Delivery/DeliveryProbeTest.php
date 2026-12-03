<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\Delivery\DeliveryProbe;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeliveryProbeTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function foreignAddresses(): iterable
    {
        yield 'another host' => ['https://example.org/'];
        yield 'a lookalike subdomain' => ['https://site.example.com.evil.test/'];
        yield 'the metadata service' => ['http://169.254.169.254/latest/meta-data/'];
        yield 'not http' => ['file:///etc/passwd'];
        yield 'gopher to loopback' => ['gopher://127.0.0.1:6379/'];
        yield 'no host' => ['/relative'];
    }

    #[DataProvider('foreignAddresses')]
    public function test_it_never_asks_anything_but_the_site_itself(string $url): void
    {
        $probe = new DeliveryProbe('https://site.example.com', 'token');

        $this->expectException(InvalidArgumentException::class);
        $probe->run($url);
    }

    public function test_only_the_storage_disk_is_asked_beyond_the_site_and_only_over_http(): void
    {
        $probe = new DeliveryProbe('https://site.example.com', 'token');

        try {
            $probe->image('assets/img/cache/sizes/a.avif', 'https://bucket.invalid');
            self::fail('a picture by path is read from the site only');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('the site itself', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $probe->storedImage('assets/img/cache/sizes/a.avif', 'file:///etc/passwd');
    }

    public function test_the_site_address_and_the_loopback_are_allowed(): void
    {
        $probe = new DeliveryProbe('https://Site.Example.com', 'token');

        $probe->assertOwnHost('https://site.example.com/assets/app.css?v=1');
        $probe->assertOwnHost('http://127.0.0.1:8088/');
        $probe->assertOwnHost('http://localhost/');
        $this->addToAssertionCount(3);
    }

    public function test_the_first_versioned_stylesheet_of_the_site_is_the_asset_checked(): void
    {
        $html =
            '<head>'
            . '<link rel="stylesheet" href="https://cdn.other.test/x.css?v=1">'
            . '<link rel="stylesheet" href="https://site.test/assets/plain.css">'
            . '<link rel="stylesheet" href="https://site.test/cosmetics/nick-styles.css?v=3">'
            . '<link href="https://site.test/assets/css/main.css?v=17&amp;x=1" rel="stylesheet">'
            . '</head>';

        self::assertSame('https://site.test/assets/css/main.css?v=17&x=1', DeliveryProbe::stylesheetOf(
            $html,
            'https://site.test',
        ));
        self::assertSame('https://site.test/assets/a.css?v=2', DeliveryProbe::stylesheetOf(
            '<link rel=stylesheet href="/assets/a.css?v=2">',
            'https://site.test',
        ));
        self::assertNull(DeliveryProbe::stylesheetOf('<p>no styles</p>', 'https://site.test'));
    }

    public function test_a_body_compressed_twice_is_caught(): void
    {
        $html = '<!doctype html><html><body>' . str_repeat('x', 2000) . '</body></html>';

        self::assertFalse(DeliveryProbe::isDoubleEncoded('gzip', (string) gzencode($html)));
        self::assertTrue(DeliveryProbe::isDoubleEncoded('gzip', (string) gzencode((string) gzencode($html))));
        self::assertFalse(DeliveryProbe::isDoubleEncoded(null, $html));
        self::assertTrue(
            DeliveryProbe::isDoubleEncoded(null, (string) gzencode($html)),
            'compressed with no Content-Encoding is garbage too',
        );
    }
}
