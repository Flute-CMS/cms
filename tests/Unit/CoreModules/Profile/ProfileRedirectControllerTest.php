<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers {
    use Flute\Tests\Unit\CoreModules\Profile\ProfileTestRuntime;
    use Flute\Tests\Unit\CoreModules\Profile\ProfileTestUrl;

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return ProfileTestRuntime::config($key, $default);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(?string $path = null, array $params = []): ProfileTestUrl
        {
            return new ProfileTestUrl($path, $params);
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Profile {
    use Flute\Core\Modules\Profile\Controllers\ProfileRedirectController;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;
    use ReflectionMethod;

    final class ProfileRedirectControllerTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            ProfileTestRuntime::reset();
            ProfileTestRuntime::$config['app.url'] = 'https://cms.test';
        }

        #[DataProvider('allowedRedirectTargets')]
        public function test_redirect_target_sanitizer_allows_relative_and_same_origin_targets(
            string $target,
            string $expected,
        ): void {
            self::assertSame($expected, $this->sanitizeRedirectTarget($target));
        }

        #[DataProvider('rejectedRedirectTargets')]
        public function test_redirect_target_sanitizer_rejects_external_or_malformed_targets(?string $target): void
        {
            self::assertNull($this->sanitizeRedirectTarget($target));
        }

        public static function allowedRedirectTargets(): array
        {
            return [
                'relative path' => ['settings', 'https://cms.test/settings'],
                'root relative path' => ['/settings', 'https://cms.test/settings'],
                'same origin absolute url' => ['https://cms.test/profile/1', 'https://cms.test/profile/1'],
            ];
        }

        public static function rejectedRedirectTargets(): array
        {
            return [
                'null' => [null],
                'blank' => ['   '],
                'protocol relative external' => ['//evil.test/path'],
                'external host' => ['https://evil.test/profile'],
                'javascript scheme' => ['javascript:alert(1)'],
                'same host different scheme' => ['http://cms.test/profile'],
                'same host different port' => ['https://cms.test:444/profile'],
            ];
        }

        private function sanitizeRedirectTarget(?string $target): ?string
        {
            $method = new ReflectionMethod(ProfileRedirectController::class, 'sanitizeRedirectTarget');

            return $method->invoke(new ProfileRedirectController(), $target);
        }
    }
}
