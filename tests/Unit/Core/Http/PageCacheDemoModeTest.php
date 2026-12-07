<?php

declare(strict_types = 1);

namespace Flute\Core\Kernel {
    use Flute\Tests\Unit\Core\Http\PageCacheDemoModeTest;

    // The unit bootstrap loads no global helpers; guarded so whichever test loads first wins.
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return $key === 'app.demo' ? PageCacheDemoModeTest::$demo : $default;
        }
    }
}

namespace Flute\Core\Support {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return $default;
        }
    }
}

namespace Flute\Tests\Unit\Core\Http {
    use Flute\Core\Kernel\PageCacheStore;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;

    final class PageCacheDemoModeTest extends FluteTestCase
    {
        public static bool $demo = false;

        protected function tearDown(): void
        {
            self::$demo = false;
        }

        public function test_a_demonstration_site_shares_no_page_between_visitors(): void
        {
            $store = new PageCacheStore();
            $request = FluteRequest::create('/servers');

            self::assertNotNull($store->buildFrontKey($request, 'g1'));

            self::$demo = true;

            self::assertNull($store->buildFrontKey($request, 'g1'));
        }
    }
}
