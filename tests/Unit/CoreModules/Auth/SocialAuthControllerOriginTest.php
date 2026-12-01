<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Controllers {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $GLOBALS['flute_social_origin_config'][$key] ?? $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\request')) {
        function request(): object
        {
            return $GLOBALS['flute_social_origin_request'];
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Auth {
    use Flute\Core\Modules\Auth\Controllers\SocialAuthController;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;

    final class SocialAuthControllerOriginTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            parent::setUp();

            $GLOBALS['flute_social_origin_config'] = [];
            $GLOBALS['flute_social_origin_request'] = new class {
                public function getSchemeAndHttpHost(): string
                {
                    return 'https://runtime.example';
                }
            };
        }

        public function test_social_popup_origin_accepts_only_http_app_url_with_host(): void
        {
            $GLOBALS['flute_social_origin_config']['app.url'] = 'https://cms.example/install?token=secret';

            self::assertSame('https://cms.example', $this->origin());
        }

        public function test_social_popup_origin_keeps_a_non_default_port(): void
        {
            $GLOBALS['flute_social_origin_config']['app.url'] = 'http://127.0.0.1:8088/';

            self::assertSame('http://127.0.0.1:8088', $this->origin());
        }

        public function test_social_popup_origin_falls_back_for_unsafe_or_broken_app_url(): void
        {
            foreach (['javascript:alert(1)', 'https://', 'not a url', '//evil.example'] as $url) {
                $GLOBALS['flute_social_origin_config']['app.url'] = $url;

                self::assertSame(
                    'https://runtime.example',
                    $this->origin(),
                    "URL {$url} must not become postMessage origin.",
                );
            }
        }

        private function origin(): string
        {
            $method = new ReflectionMethod(SocialAuthController::class, 'getSiteOrigin');

            return $method->invoke(new SocialAuthController());
        }
    }
}
