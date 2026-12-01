<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers {
    // Unit env loads no global helpers; the unexpected-failure branch logs.
    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(string $channel = ''): \Psr\Log\LoggerInterface
        {
            return new \Psr\Log\NullLogger();
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin\MainSettings {
    use Flute\Admin\Packages\MainSettings\Handlers\ConnectFluteKeyAction;
    use Flute\Core\Platform\Exceptions\PlatformException;
    use Flute\Core\Platform\Exceptions\PlatformRateLimitException;
    use Flute\Tests\Support\FluteTestCase;
    use GuzzleHttp\Exception\ConnectException;
    use GuzzleHttp\Psr7\Request;
    use RuntimeException;

    /**
     * Where a failed bind is reported: a refused key under the field (the admin fixes
     * the key), a platform that could not be asked above the form (the admin retries).
     */
    final class ConnectFluteKeyActionTest extends FluteTestCase
    {
        public static function setUpBeforeClass(): void
        {
            parent::setUpBeforeClass();
            require_once dirname(__DIR__, 4) . '/Support/translator_stub.php';
        }

        public function test_refused_key_lands_on_the_field(): void
        {
            foreach ([
                'license.not_found',
                'license.inactive',
                'license.max_activations',
                'license.bad_domain',
                'license.something_new',
            ] as $code) {
                $errors = ConnectFluteKeyAction::failure(new PlatformException('x', $code, null, [], 422), 'site.test');

                self::assertSame(['flute_key'], array_keys($errors), $code);
            }
        }

        public function test_domain_mismatch_names_the_domain(): void
        {
            $errors = ConnectFluteKeyAction::failure(
                new PlatformException('x', 'license.bad_domain', null, [], 403),
                'site.test',
            );

            self::assertStringContainsString('site.test', $errors['flute_key']);
        }

        public function test_unreachable_platform_is_a_form_message(): void
        {
            $offline = new ConnectException('down', new Request('POST', 'https://api.flute-cms.com'));
            $outage = new PlatformException('x', '', null, [], 503);
            // The endpoint exists nowhere yet (HTML 404, no envelope): the key was never judged.
            $missing = new PlatformException('x', '', null, [], 404);
            $limited = new PlatformRateLimitException('x', '', null, [], 429);

            foreach ([$offline, $outage, $missing, $limited, new RuntimeException('boom')] as $e) {
                self::assertSame(['_form'], array_keys(ConnectFluteKeyAction::failure($e, 'site.test')), $e::class);
            }
        }
    }
}
