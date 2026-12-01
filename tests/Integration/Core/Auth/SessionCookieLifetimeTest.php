<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\SessionService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SessionCookieLifetimeTest extends IntegrationTestCase
{
    public function test_the_session_cookie_ends_with_the_browser_even_when_remember_me_is_on(): void
    {
        $this->bootApp();
        $config = app(ConfigurationService::class);
        $config->set('auth.remember_me', true);
        $config->set('auth.remember_me_duration', 2592000);
        $config->set('app.session.lifetime', 0);

        $service = app(SessionService::class);
        $options = ( new ReflectionMethod($service, 'buildCookieOptions') )->invoke($service);
        $idle = ( new ReflectionMethod($service, 'resolveGcMaxLifetime') )->invoke($service, 0);

        self::assertSame(0, $options['lifetime']);
        self::assertLessThan(2592000, $idle);
    }
}
