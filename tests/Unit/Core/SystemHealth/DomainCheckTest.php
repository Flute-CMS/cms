<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\SystemHealth;

use Flute\Core\SystemHealth\Checks\DomainCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DomainCheckTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function hosts(): iterable
    {
        yield 'same host' => ['example.com', 'example.com', true];
        yield 'subdomain' => ['example.com', 'shop.example.com', true];
        yield 'other domain' => ['example.com', 'example.net', false];
        yield 'suffix without a dot' => ['example.com', 'badexample.com', false];
        yield 'subdomain of localhost' => ['localhost', 'site.localhost', false];
        yield 'subdomain of an address' => ['10.0.0.1', 'a.10.0.0.1', false];
    }

    /** @return iterable<string, array{string, string}> */
    public static function domains(): iterable
    {
        yield 'port' => ['localhost:8088', 'localhost'];
        yield 'url with a path' => ['https://Example.com:8443/admin', 'example.com'];
        yield 'trailing dot and www' => ['www.example.com.', 'example.com'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('domains')]
    public function test_domains_compare_without_port_case_or_trailing_dot(string $raw, string $normalized): void
    {
        self::assertSame($normalized, DomainCheck::normalize($raw));
    }

    #[DataProvider('hosts')]
    public function test_licensed_domain_covers_its_subdomains_only(string $domain, string $host, bool $covered): void
    {
        self::assertSame($covered, DomainCheck::covers($domain, $host));
    }
}
