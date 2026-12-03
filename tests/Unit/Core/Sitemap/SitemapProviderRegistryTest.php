<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Sitemap;

use Flute\Core\Contracts\SitemapProvider;
use Flute\Core\Sitemap\SitemapProviderRegistry;
use Flute\Tests\Support\FluteTestCase;

final class SitemapProviderRegistryTest extends FluteTestCase
{
    private function provider(): SitemapProvider
    {
        return new class implements SitemapProvider {
            public function urls(): iterable
            {
                return [];
            }
        };
    }

    public function test_registers_and_lists_providers(): void
    {
        $registry = new SitemapProviderRegistry();
        self::assertSame([], $registry->all());

        $a = $this->provider();
        $b = $this->provider();
        $registry->register($a);
        $registry->register($b);

        self::assertSame([$a, $b], $registry->all());
    }

    public function test_registration_is_idempotent_for_same_instance(): void
    {
        $registry = new SitemapProviderRegistry();
        $a = $this->provider();

        $registry->register($a);
        $registry->register($a);

        self::assertCount(1, $registry->all());
    }
}
