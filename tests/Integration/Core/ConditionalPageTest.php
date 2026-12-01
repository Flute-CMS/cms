<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Kernel\BlockedAddresses;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

/** An unchanged page or fragment the browser already holds is answered 304 by its ETag. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ConditionalPageTest extends IntegrationTestCase
{
    private ?App $app = null;

    public function test_an_htmx_answer_carries_an_etag_and_is_revalidated_not_stored(): void
    {
        $response = $this->answer([]);

        $etag = (string) $response->headers->get('ETag');
        self::assertNotSame('', $etag);
        $cache = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-cache', $cache);
        self::assertStringNotContainsString('no-store', $cache);

        $again = $this->answer(['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertSame(304, $again->getStatusCode());
        self::assertSame('', (string) $again->getContent());

        self::assertSame(200, $this->answer(['HTTP_IF_NONE_MATCH' => '"other"'])->getStatusCode());
    }

    public function test_a_guest_page_differing_only_in_its_fresh_csrf_token_is_unchanged(): void
    {
        $page = static fn(string $token): string => (
            '<meta name="csrf-token" content="stateless:' . $token . '"><main id="main">same</main>'
        );
        $first = $this->answer([], [], $page('1792082886:d202f1b039eeab2f35678cb6:8a47f0de3f'));
        $again = $this->answer(
            ['HTTP_IF_NONE_MATCH' => (string) $first->headers->get('ETag')],
            [],
            $page('1792082887:57931ba0d8de4a80225bc389:eb0e69e2a4'),
        );

        self::assertSame(304, $again->getStatusCode());
    }

    public function test_an_answer_that_asked_not_to_be_stored_keeps_it_and_gets_no_etag(): void
    {
        $response = $this->answer([], ['Cache-Control' => 'no-store, private']);

        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('ETag'));
    }

    public function test_an_answer_carrying_a_toast_is_never_a_304(): void
    {
        $etag = (string) $this->answer([])->headers->get('ETag');
        $toast = $this->answer(['HTTP_IF_NONE_MATCH' => $etag], ['X-Toasts' => '[{"type":"success"}]']);

        self::assertSame(200, $toast->getStatusCode());
        self::assertFalse($toast->headers->has('ETag'));
    }

    public function test_a_full_page_is_revalidated_by_its_etag_and_never_kept_or_stored(): void
    {
        $this->app ??= $this->bootApp('/');
        config()->set('app.development_mode', false);

        $response = $this->answer([], [], '<main id="main">same page</main>', false);
        $cache = (string) $response->headers->get('Cache-Control');

        self::assertStringContainsString('no-cache', $cache);
        self::assertStringContainsString('private', $cache);
        self::assertStringNotContainsString('max-age', $cache);
        self::assertStringNotContainsString('no-store', $cache);
        self::assertSame(
            304,
            $this->answer(
                ['HTTP_IF_NONE_MATCH' => (string) $response->headers->get('ETag')],
                [],
                '<main id="main">same page</main>',
                false,
            )->getStatusCode(),
        );
    }

    public function test_a_route_marked_noindex_says_so_in_a_header_even_without_a_layout(): void
    {
        self::assertSame('noindex, follow', $this->answer([], [], 'fragment', true, [
            '_noindex' => true,
        ])->headers->get('X-Robots-Tag'));
        self::assertFalse($this->answer([])->headers->has('X-Robots-Tag'));
    }

    public function test_a_stored_page_the_browser_already_has_is_a_304(): void
    {
        $this->app ??= $this->bootApp('/');
        BlockedAddresses::refresh();
        $directory = rtrim((string) config('cache.directory'), '/\\') . '/page-front';
        $key = 'test-' . bin2hex(random_bytes(6));
        @mkdir($directory, 0o777, true);
        file_put_contents($directory . '/' . $key . '.bin', serialize([
            'body' => '<main>stored</main>',
            'status' => 200,
            'headers' => ['etag' => ['"stored"']],
            'expires' => time() + 60,
        ]));

        try {
            $store = new PageCacheStore();
            $fresh = $store->readFront($key, FluteRequest::create('/'));
            $again = $store->readFront($key, FluteRequest::create('/', server: ['HTTP_IF_NONE_MATCH' => '"stored"']));
            config()->set('app.maintenance_mode', true);
            $closed = $store->readFront($key, FluteRequest::create('/'));
        } finally {
            @unlink($directory . '/' . $key . '.bin');
        }

        self::assertSame(200, $fresh?->getStatusCode());
        self::assertSame(304, $again?->getStatusCode());
        self::assertSame('', (string) $again?->getContent());
        self::assertNull($closed);
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $headers
     * @param array<string, mixed>  $attributes
     */
    private function answer(
        array $server,
        array $headers = [],
        string $content = '<main id="main">same page</main>',
        bool $htmx = true,
        array $attributes = [],
    ): Response {
        $app = $this->app ??= $this->bootApp('/');
        $request = FluteRequest::create('/', 'GET', server: ( $htmx ? ['HTTP_HX_REQUEST' => 'true'] : [] ) + $server);
        $request->attributes->add($attributes);
        $app->bind(FluteRequest::class, $request);
        $event = new ResponseEvent(new Response($content, 200, ['Content-Type' => 'text/html'] + $headers));
        HeadersListener::onRouteResponse($event);

        return $event->getResponse();
    }
}
