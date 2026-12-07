<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Kernel\BlockedAddresses;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Theme\ThemeCacheKeys;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The anonymous page cache serves and stores before routing and auth, so keys exclude every auth-cookie request; restricted responses (302/403) are never stored.
 * is_performance() is false in tests, so the contract is checked through buildKey()/shouldStore().
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionPageCacheVariationTest extends IntegrationTestCase
{
    public function test_anonymous_get_has_key_but_auth_cookie_bypasses(): void
    {
        $this->bootApp('/');
        $store = new PageCacheStore();
        $sessionConfig = (array) config('app.session', []);
        $sessionName = (string) ( $sessionConfig['name'] ?? 'flute_session' );

        $anon = FluteRequest::create('/access-parity', 'GET');
        $key = $store->buildKey($anon);
        self::assertIsString($key, 'анонимный GET кэшируем');
        self::assertStringStartsWith('page_cache.', $key);

        $withSession = FluteRequest::create('/access-parity', 'GET');
        $withSession->cookies->set($sessionName, 'abc');
        self::assertNull(
            $store->buildKey($withSession),
            'session-cookie → обход кэша: авторизованный не получит anonymous-вариант',
        );

        $withRemember = FluteRequest::create('/access-parity', 'GET');
        $withRemember->cookies->set('remember_token', 'abc');
        self::assertNull($store->buildKey($withRemember), 'remember-cookie → обход кэша');

        $post = FluteRequest::create('/access-parity', 'POST');
        self::assertNull($store->buildKey($post), 'не-GET не кэшируется');
    }

    /** The copy served before the app boots: keyed by raw request facts only, never for a signed-in visitor. */
    public function test_the_early_copy_follows_everything_the_page_varies_by_and_expires(): void
    {
        $this->bootApp('/');
        $store = new PageCacheStore();
        $sessionName = (string) ( ( (array) config('app.session', []) )['name'] ?? 'flute_session' );
        $request = static function (
            array $server = [],
            array $cookies = [],
            string $uri = '/early-copy',
        ): FluteRequest {
            $made = FluteRequest::create($uri, 'GET', [], $cookies, [], $server);

            return $made;
        };

        $key = $store->buildFrontKey($request());
        $backendKey = $store->buildKey($request());
        self::assertIsString($key);
        self::assertIsString($backendKey);
        self::assertSame($key, $store->buildFrontKey($request()), 'the same request, the same copy');

        foreach ([
            'language header' => $request(['HTTP_ACCEPT_LANGUAGE' => 'ru']),
            'language cookie' => $request([], ['current_lang' => 'ru']),
            'device' => $request(['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone) Mobile']),
            'theme cookie' => $request([], ['theme' => 'light']),
            'host' => $request(['HTTP_HOST' => 'other.test']),
            'scheme' => $request([], [], 'https://localhost/early-copy'),
            'port' => $request([], [], 'http://localhost:8080/early-copy'),
            'query' => $request([], [], '/early-copy?page=2'),
            'htmx fragment' => $request(['HTTP_HX_REQUEST' => 'true', 'HTTP_HX_TARGET' => 'main']),
        ] as $what => $other) {
            self::assertNotSame($key, $store->buildFrontKey($other), $what . ' picks another copy');
            self::assertNotSame($backendKey, $store->buildKey($other), $what . ' partitions the backend cache');
        }

        self::assertNull($store->buildFrontKey($request([], [$sessionName => 'abc'])), 'a session never gets the copy');
        self::assertNull($store->buildFrontKey($request([], ['remember_token' => 'abc'])));
        self::assertNull($store->buildFrontKey($request([], [], '/admin/users')));
        self::assertNull($store->buildFrontKey(FluteRequest::create('/early-copy', 'POST')));

        $body = str_repeat('<p>stored</p>', 200);
        $entry = [
            'body' => $body,
            'status' => 200,
            'headers' => ['content-type' => ['text/html']],
            'gzip' => gzencode($body),
        ];

        // Before the app boots a copy is served only while the list of blocked addresses is fresh; a new checkout has none yet.
        BlockedAddresses::refresh();

        try {
            PageCacheStore::writeFront($key, $entry + ['expires' => time() + 30]);
            $plain = $store->readFront($key, $request());
            self::assertNotNull($plain);
            self::assertSame($body, $plain->getContent());
            self::assertSame('HIT', $plain->headers->get('X-Page-Cache'));

            $packed = $store->readFront($key, $request(['HTTP_ACCEPT_ENCODING' => 'gzip, br']));
            self::assertSame('gzip', $packed?->headers->get('Content-Encoding'));
            self::assertSame($body, gzdecode((string) $packed?->getContent()));

            PageCacheStore::writeFront($key, $entry + ['expires' => time() - 1]);
            self::assertNull($store->readFront($key, $request()), 'an expired copy is not served');

            PageCacheStore::writeFront($key, $entry + ['expires' => time() + 30]);
            PageCacheStore::flush();
            self::assertNull($store->readFront($key, $request()), 'a publish drops the copy too');
            PageCacheStore::writeFront($key, $entry + ['expires' => time() + 30]);
            self::assertNotSame($key, $store->buildFrontKey($request()));
            self::assertNotSame($backendKey, $store->buildKey($request()));

            $currentKey = $store->buildFrontKey($request());
            self::assertIsString($currentKey);
            PageCacheStore::writeFront($currentKey, $entry + ['expires' => time() + 30]);
            ThemeCacheKeys::flushAll();
            self::assertNull($store->readFront($currentKey, $request()));
        } finally {
            PageCacheStore::forgetFront();
        }
    }

    public function test_restricted_responses_are_never_stored(): void
    {
        $this->bootApp('/');
        $store = new PageCacheStore();
        $request = FluteRequest::create('/access-parity', 'GET');
        $body = str_repeat('x', 200);

        // guests-only / permission answers: a 403 is not cached
        self::assertFalse($store->shouldStore($request, new Response($body, 403)));
        // logged-in-only for a guest: the /login redirect is not cached
        self::assertFalse($store->shouldStore($request, new RedirectResponse('/login', 302)));
        // an answer with Set-Cookie is not cached (the session CSRF pair)
        $withCookie = new Response($body, 200);
        $withCookie->headers->set('Set-Cookie', 'flute_session=abc; path=/');
        self::assertFalse($store->shouldStore($request, $withCookie));
        // a public 200 is cached
        self::assertTrue($store->shouldStore($request, new Response($body, 200)));
    }
}
