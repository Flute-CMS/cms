<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SharedCacheHeadersTest extends IntegrationTestCase
{
    private ?App $app = null;

    public function test_an_anonymous_json_answer_may_be_kept_by_a_shared_cache(): void
    {
        $response = $this->answer([]);

        self::assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        self::assertContains('Cookie', $response->getVary());
        self::assertContains('Authorization', $response->getVary());
    }

    public function test_an_error_is_never_made_public(): void
    {
        foreach ([401, 404, 500] as $status) {
            self::assertStringNotContainsString(
                'public',
                (string) $this->answer([], status: $status)->headers->get('Cache-Control'),
            );
        }
    }

    public function test_an_answer_to_any_cookie_of_the_visitor_is_private(): void
    {
        self::assertStringNotContainsString('public', $this->cacheControl([], cookies: ['cart' => '1']));
        self::assertStringContainsString('public', $this->cacheControl([], cookies: ['theme' => 'dark']));
    }

    public function test_an_answer_to_a_bearer_token_is_private(): void
    {
        $cache = $this->cacheControl(['HTTP_AUTHORIZATION' => 'Bearer abc']);

        self::assertStringContainsString('private', $cache);
        self::assertStringNotContainsString('public', $cache);
    }

    public function test_an_answer_to_a_session_cookie_is_private(): void
    {
        $cache = $this->cacheControl([], cookies: ['flute_session' => 'abc']);

        self::assertStringContainsString('private', $cache);
        self::assertStringNotContainsString('public', $cache);
    }

    public function test_a_redirect_keeps_the_lifetime_its_controller_named(): void
    {
        $app = $this->app ??= $this->bootApp('/api/example');
        foreach ([true, false] as $development) {
            config()->set('app.development_mode', $development);
            $app->bind(FluteRequest::class, FluteRequest::create('/files/example', cookies: [
                'flute_session' => 'abc',
            ]));
            $event = new ResponseEvent(new RedirectResponse('https://cdn.example/file', 302, [
                'Cache-Control' => 'private, max-age=600',
            ]));
            HeadersListener::onRouteResponse($event);

            self::assertSame('max-age=600, private', $event->getResponse()->headers->get('Cache-Control'));
        }
    }

    public function test_an_answer_to_a_post_is_never_made_public(): void
    {
        self::assertStringNotContainsString('public', $this->cacheControl([], 'POST'));
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $cookies
     */
    private function cacheControl(array $server, string $method = 'GET', array $cookies = []): string
    {
        return (string) $this->answer($server, $method, $cookies)->headers->get('Cache-Control');
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $cookies
     */
    private function answer(array $server, string $method = 'GET', array $cookies = [], int $status = 200): Response
    {
        $app = $this->app ??= $this->bootApp('/api/example');
        config()->set('app.development_mode', false);
        $GLOBALS['zz_shared_cache_performance'] = true;

        $app->bind(FluteRequest::class, FluteRequest::create(
            '/api/example',
            $method,
            cookies: $cookies,
            server: $server,
        ));
        $event = new ResponseEvent(new Response('{"me":1}', $status, ['Content-Type' => 'application/json']));
        HeadersListener::onRouteResponse($event);

        return $event->getResponse();
    }
}

namespace Flute\Core\Listeners;

/** A test run is always debug, and debug switches performance mode off. */
function is_performance(): bool
{
    return !empty($GLOBALS['zz_shared_cache_performance']) || \is_performance();
}
