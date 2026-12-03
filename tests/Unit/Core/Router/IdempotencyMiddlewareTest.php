<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares {
    // Shadows the global helpers; config() is left alone so sibling tests' shadows do not collide.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class {
                public function warning(string $message, array $context = []): void
                {
                }

                public function error(string $message, array $context = []): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Router {
    use Flute\Core\Cache\Contracts\CacheInterface;
    use Flute\Core\Http\ApiActor;
    use Flute\Core\Router\Middlewares\IdempotencyMiddleware;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\File\UploadedFile;
    use Symfony\Component\HttpFoundation\Response;
    use Symfony\Component\HttpKernel\Exception\HttpException;

    /**
     * In-memory CacheInterface for unit assertions; implements only what the middleware calls.
     */
    final class ArrayCache implements CacheInterface
    {
        /** @var array<string, mixed> */
        public array $store = [];

        public function get(string $key, $default = null)
        {
            return $this->store[$key] ?? $default;
        }

        public function set(string $key, $value, int $ttl = 0, array $tags = []): bool
        {
            $this->store[$key] = $value;

            return true;
        }

        public function has(string $key): bool
        {
            return array_key_exists($key, $this->store);
        }

        public function callback(string $key, callable $callback, int $ttl = 0, array $tags = [])
        {
            return $this->store[$key] ?? ( $this->store[$key] = $callback() );
        }

        public function delete(string $key): bool
        {
            unset($this->store[$key]);

            return true;
        }

        public function clear(): bool
        {
            $this->store = [];

            return true;
        }

        public function tagKey(string $tag, string $key): void
        {
        }

        public function deleteByTag(string $tag): void
        {
        }

        public function deleteImmediately(string $key): bool
        {
            return $this->delete($key);
        }
    }

    /** A cache whose every operation throws — exercises the fail-soft path. */
    final class ExplodingCache implements CacheInterface
    {
        public function get(string $key, $default = null)
        {
            throw new \RuntimeException('cache down');
        }

        public function set(string $key, $value, int $ttl = 0, array $tags = []): bool
        {
            throw new \RuntimeException('cache down');
        }

        public function has(string $key): bool
        {
            throw new \RuntimeException('cache down');
        }

        public function callback(string $key, callable $callback, int $ttl = 0, array $tags = [])
        {
            throw new \RuntimeException('cache down');
        }

        public function delete(string $key): bool
        {
            throw new \RuntimeException('cache down');
        }

        public function clear(): bool
        {
            throw new \RuntimeException('cache down');
        }

        public function tagKey(string $tag, string $key): void
        {
        }

        public function deleteByTag(string $tag): void
        {
        }

        public function deleteImmediately(string $key): bool
        {
            throw new \RuntimeException('cache down');
        }
    }

    final class IdempotencyMiddlewareTest extends FluteTestCase
    {
        /**
         * Explicit enabled/ttl: the test must not depend on which namespaced config() shadow wins.
         */
        public function test_one_key_of_two_signed_in_users_gives_two_independent_answers(): void
        {
            $cache = new ArrayCache();
            $as = static fn(string $who): IdempotencyMiddleware => new class($cache, true, 3600, $who) extends
                IdempotencyMiddleware {
                public function __construct(
                    CacheInterface $cache,
                    bool $enabled,
                    int $ttl,
                    private readonly string $who,
                ) {
                    parent::__construct($cache, $enabled, $ttl);
                }

                protected function sessionIdentity(): ?string
                {
                    return $this->who;
                }
            };
            $open = static fn(string $prize): \Closure => static fn(): Response => new Response(
                '{"round":"' . $prize . '"}',
                201,
                ['Content-Type' => 'application/json'],
            );

            $alice = $as('user:1')->handle($this->request('POST', '/cases/open', '{"case":7}', 'k-1'), $open('alice'));
            $bob = $as('user:2')->handle($this->request('POST', '/cases/open', '{"case":7}', 'k-1'), $open('bob'));
            $again = $as('user:1')->handle($this->request('POST', '/cases/open', '{"case":7}', 'k-1'), $open('never'));

            self::assertSame('{"round":"alice"}', $alice->getContent());
            self::assertSame(
                '{"round":"bob"}',
                $bob->getContent(),
                'another user with the same key and body ran his own request',
            );
            self::assertFalse($bob->headers->has(IdempotencyMiddleware::REPLAY_HEADER));
            self::assertSame('{"round":"alice"}', $again->getContent());
            self::assertSame('true', $again->headers->get(IdempotencyMiddleware::REPLAY_HEADER));
        }

        public function test_a_plain_form_carries_the_key_in_a_hidden_field(): void
        {
            $middleware = $this->make(new ArrayCache());
            $runs = 0;
            $next = static function () use (&$runs): Response {
                return new Response('saved ' . ++$runs, 200);
            };
            $submit = static fn(): FluteRequest => FluteRequest::create('/tickets', 'POST', [
                IdempotencyMiddleware::FIELD => 'form-1',
                'text' => 'hello',
            ]);

            self::assertSame('saved 1', $middleware->handle($submit(), $next)->getContent());
            $second = $middleware->handle($submit(), $next);

            self::assertSame('saved 1', $second->getContent(), 'the double submit is answered from the first one');
            self::assertSame('true', $second->headers->get(IdempotencyMiddleware::REPLAY_HEADER));
            self::assertSame(1, $runs);
        }

        public function test_a_form_answered_with_a_redirect_is_repeated_with_its_address(): void
        {
            $middleware = $this->make(new ArrayCache());
            $next = static fn(): Response => new Response('', 302, ['Location' => '/tickets/7']);
            $submit = static fn(): FluteRequest => FluteRequest::create('/tickets', 'POST', [
                IdempotencyMiddleware::FIELD => 'form-2',
            ]);

            $middleware->handle($submit(), $next);
            $second = $middleware->handle($submit(), $next);

            self::assertSame(302, $second->getStatusCode());
            self::assertSame('/tickets/7', $second->headers->get('Location'));
            self::assertSame('true', $second->headers->get(IdempotencyMiddleware::REPLAY_HEADER));
        }

        public function test_a_multipart_form_with_other_fields_or_another_file_is_another_request(): void
        {
            $middleware = $this->make(new ArrayCache());
            $next = static fn(): Response => new Response('saved', 200);
            $file = static function (string $bytes): UploadedFile {
                $path = (string) tempnam(sys_get_temp_dir(), 'idem');
                file_put_contents($path, $bytes);

                return new UploadedFile($path, 'a.png', 'image/png', null, true);
            };
            $submit = static fn(string $text, string $bytes): FluteRequest => FluteRequest::create(
                '/tickets',
                'POST',
                [IdempotencyMiddleware::FIELD => 'form-3', 'text' => $text],
                [],
                ['attachment' => $file($bytes)],
                ['CONTENT_TYPE' => 'multipart/form-data; boundary=x'],
            );

            $middleware->handle($submit('hello', 'one'), $next);
            self::assertSame(
                'true',
                $middleware->handle($submit('hello', 'one'), $next)->headers->get(IdempotencyMiddleware::REPLAY_HEADER),
            );

            foreach ([['other', 'one'], ['hello', 'two']] as [$text, $bytes]) {
                try {
                    $middleware->handle($submit($text, $bytes), $next);
                    self::fail('The key of another form must not be answered with the first one.');
                } catch (HttpException $e) {
                    self::assertSame(409, $e->getStatusCode(), 'a person gets the error page, not the API envelope');
                }
            }
        }

        public function test_a_refused_form_is_not_stored_so_the_corrected_one_runs(): void
        {
            $middleware = $this->make(new ArrayCache());
            $submit = static fn(string $text): FluteRequest => FluteRequest::create('/tickets', 'POST', [
                IdempotencyMiddleware::FIELD => 'form-4',
                'text' => $text,
            ]);

            $refused = $middleware->handle($submit(''), static fn(): Response => new Response('fill it in', 422));
            $fixed = $middleware->handle($submit('hello'), static fn(): Response => new Response('saved', 200));

            self::assertSame(422, $refused->getStatusCode());
            self::assertSame('saved', $fixed->getContent());
            self::assertFalse($fixed->headers->has(IdempotencyMiddleware::REPLAY_HEADER));
        }

        public function test_without_anyone_to_scope_by_nothing_is_stored(): void
        {
            $cache = new ArrayCache();
            $middleware = new class($cache, true, 86400) extends IdempotencyMiddleware {
                protected function sessionIdentity(): ?string
                {
                    return null;
                }
            };
            $runs = 0;
            $next = static function () use (&$runs): Response {
                return new Response('visitor ' . ++$runs, 200);
            };

            $middleware->handle($this->request('POST', '/api/orders', '{}', 'shared'), $next);
            $second = $middleware->handle($this->request('POST', '/api/orders', '{}', 'shared'), $next);

            self::assertSame('visitor 2', $second->getContent(), 'a second visitor never gets the first one\'s answer');
        }

        public function test_an_oversized_answer_is_not_kept(): void
        {
            $middleware = $this->make(new ArrayCache());
            $runs = 0;
            $next = static function () use (&$runs): Response {
                $runs++;

                return new Response(str_repeat('x', 1_048_577), 200);
            };

            $middleware->handle($this->request('POST', '/api/orders', '{}', 'big'), $next);
            $middleware->handle($this->request('POST', '/api/orders', '{}', 'big'), $next);

            self::assertSame(2, $runs);
        }

        public function test_a_guest_keeps_only_a_small_answer(): void
        {
            $runs = 0;
            $next = static function () use (&$runs): Response {
                $runs++;

                return new Response(str_repeat('x', 70_000), 200);
            };
            $user = new class(new ArrayCache(), true, 86400) extends IdempotencyMiddleware {
                protected function sessionIdentity(): ?string
                {
                    return 'user:1';
                }
            };

            foreach ([$this->make(new ArrayCache()), $user] as $middleware) {
                $middleware->handle($this->request('POST', '/api/orders', '{}', 'mid'), $next);
                $middleware->handle($this->request('POST', '/api/orders', '{}', 'mid'), $next);
            }

            self::assertSame(3, $runs, 'the guest ran twice, the signed-in user once');
        }

        public function test_another_query_is_not_the_same_request(): void
        {
            $middleware = $this->make(new ArrayCache());
            $first = $middleware->handle(
                $this->request('POST', '/api/orders?a=1', '{}', 'q'),
                static fn(): Response => new Response('one', 200),
            );
            $second = $middleware->handle(
                $this->request('POST', '/api/orders?a=2', '{}', 'q'),
                static fn(): Response => new Response('two', 200),
            );

            self::assertSame('one', $first->getContent());
            self::assertNotSame('one', $second->getContent());
            self::assertFalse($second->headers->has(IdempotencyMiddleware::REPLAY_HEADER));
        }

        public function test_a_streamed_answer_is_not_replayed_as_an_empty_page(): void
        {
            $middleware = $this->make(new ArrayCache());
            $runs = 0;
            $next = static function () use (&$runs): Response {
                $runs++;

                return new \Symfony\Component\HttpFoundation\StreamedResponse(static function (): void {
                    echo 'export';
                });
            };

            $middleware->handle($this->request('POST', '/api/export', '{}', 'stream'), $next);
            $second = $middleware->handle($this->request('POST', '/api/export', '{}', 'stream'), $next);

            self::assertSame(2, $runs);
            self::assertFalse($second->headers->has(IdempotencyMiddleware::REPLAY_HEADER));
        }

        private function make(CacheInterface $cache, bool $enabled = true): IdempotencyMiddleware
        {
            return new class($cache, $enabled, 86400) extends IdempotencyMiddleware {
                protected function sessionIdentity(): ?string
                {
                    return 'session:test';
                }
            };
        }

        public function test_first_request_runs_handler_and_stores_response(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            $calls = 0;
            $request = $this->request('POST', '/api/orders', '{"amount":10}', 'abc-123');

            $response = $middleware->handle($request, static function () use (&$calls): Response {
                $calls++;

                return new Response('{"id":1}', 201);
            });

            self::assertSame(1, $calls);
            self::assertSame(201, $response->getStatusCode());
            self::assertSame('{"id":1}', $response->getContent());
            self::assertNull($response->headers->get(IdempotencyMiddleware::REPLAY_HEADER));

            $storeKeys = array_filter(array_keys($cache->store), static fn(string $k): bool => str_starts_with(
                $k,
                'idem.resp.',
            ));
            self::assertCount(1, $storeKeys);
            $lockKeys = array_filter(array_keys($cache->store), static fn(string $k): bool => str_starts_with(
                $k,
                'idem:lock:',
            ));
            self::assertCount(0, $lockKeys);
        }

        public function test_replay_returns_stored_body_and_replay_header_without_rerunning(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            $calls = 0;
            $handler = static function () use (&$calls): Response {
                $calls++;

                return new Response('{"id":1}', 201, ['Content-Type' => 'application/json']);
            };

            $first = $this->request('POST', '/api/orders', '{"amount":10}', 'same-key');
            $middleware->handle($first, $handler);

            $replayReq = $this->request('POST', '/api/orders', '{"amount":10}', 'same-key');
            $replay = $middleware->handle($replayReq, $handler);

            self::assertSame(1, $calls, 'Handler must not re-run on replay.');
            self::assertSame(201, $replay->getStatusCode());
            self::assertSame('{"id":1}', $replay->getContent());
            self::assertSame('true', $replay->headers->get(IdempotencyMiddleware::REPLAY_HEADER));
            self::assertSame('application/json', $replay->headers->get('Content-Type'));
        }

        public function test_same_key_different_body_returns_conflict(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            $handler = static fn(): Response => new Response('ok', 200);

            $first = $this->request('POST', '/api/orders', '{"amount":10}', 'dup-key');
            $middleware->handle($first, $handler);

            $calls = 0;
            $conflictReq = $this->request('POST', '/api/orders', '{"amount":999}', 'dup-key');
            $response = $middleware->handle($conflictReq, static function () use (&$calls): Response {
                $calls++;

                return new Response('ok', 200);
            });

            self::assertSame(0, $calls, 'Conflicting replay must not run the handler.');
            self::assertSame(409, $response->getStatusCode());

            $body = json_decode((string) $response->getContent(), true);

            self::assertIsArray($body);
            self::assertSame(['data', 'meta', 'errors'], array_keys($body));
            self::assertSame('idempotency_conflict', $body['errors'][0]['code'] ?? null);
        }

        public function test_in_flight_marker_blocks_concurrent_same_key_request(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            // Hold the in-flight lock the middleware would take, as a still-running first request.
            $scope = hash('sha256', 'session:test' . "\0" . 'busy-key');
            $held = \Flute\Core\Resilience\Locks::acquire(IdempotencyMiddleware::LOCK_PREFIX . $scope, 60);
            self::assertNotNull($held, 'Test could not seed the in-flight lock.');

            try {
                $calls = 0;
                $request = $this->request('POST', '/api/orders', '{"amount":10}', 'busy-key');
                $response = $middleware->handle($request, static function () use (&$calls): Response {
                    $calls++;

                    return new Response('ok', 200);
                });

                self::assertSame(0, $calls, 'A concurrent same-key request must not run the handler.');
                self::assertSame(409, $response->getStatusCode());
            } finally {
                $held->release();
            }
        }

        public function test_missing_header_passes_through_unchanged(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            $calls = 0;
            $request = $this->request('POST', '/api/orders', '{"amount":10}', null);
            $response = $middleware->handle($request, static function () use (&$calls): Response {
                $calls++;

                return new Response('ok', 200);
            });

            self::assertSame(1, $calls);
            self::assertSame('ok', $response->getContent());
            self::assertNull($response->headers->get(IdempotencyMiddleware::REPLAY_HEADER));
            self::assertSame([], $cache->store, 'No header → cache untouched.');
        }

        public function test_safe_get_method_passes_through_even_with_header(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            $calls = 0;
            $request = $this->request('GET', '/api/orders', '', 'key-on-get');
            $response = $middleware->handle($request, static function () use (&$calls): Response {
                $calls++;

                return new Response('ok', 200);
            });

            self::assertSame(1, $calls);
            self::assertSame([], $cache->store);
        }

        public function test_cache_down_fails_soft_and_proceeds(): void
        {
            $middleware = $this->make(new ExplodingCache());

            $calls = 0;
            $request = $this->request('POST', '/api/orders', '{"amount":10}', 'any-key');
            $response = $middleware->handle($request, static function () use (&$calls): Response {
                $calls++;

                return new Response('ok', 200);
            });

            self::assertSame(1, $calls, 'Fail-soft: handler still runs when cache is down.');
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('ok', $response->getContent());
        }

        public function test_disabled_flag_makes_middleware_inert(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache, false);

            $first = $this->request('POST', '/api/orders', '{"amount":10}', 'flag-key');
            $middleware->handle($first, static fn(): Response => new Response('one', 200));

            $calls = 0;
            $second = $this->request('POST', '/api/orders', '{"amount":10}', 'flag-key');
            $response = $middleware->handle($second, static function () use (&$calls): Response {
                $calls++;

                return new Response('two', 200);
            });

            self::assertSame(1, $calls);
            self::assertSame('two', $response->getContent());
            self::assertSame([], $cache->store);
        }

        public function test_different_actor_scopes_keys_separately(): void
        {
            $cache = new ArrayCache();
            $middleware = $this->make($cache);

            $handler = static fn(): Response => new Response('ok', 200);

            $reqA = $this->request('POST', '/api/orders', '{"amount":10}', 'shared-key');
            $reqA->attributes->set(ApiActor::REQUEST_ATTRIBUTE, new ApiActor(1, [], 'A'));
            $middleware->handle($reqA, $handler);

            // Same key and body under another API key: a different scope, not a conflict.
            $calls = 0;
            $reqB = $this->request('POST', '/api/orders', '{"amount":10}', 'shared-key');
            $reqB->attributes->set(ApiActor::REQUEST_ATTRIBUTE, new ApiActor(2, [], 'B'));
            $response = $middleware->handle($reqB, static function () use (&$calls): Response {
                $calls++;

                return new Response('ok', 200);
            });

            self::assertSame(1, $calls);
            self::assertSame(200, $response->getStatusCode());
        }

        private function request(string $method, string $path, string $body, ?string $idemKey): FluteRequest
        {
            $request = FluteRequest::create($path, $method, [], [], [], [], $body);
            if ($idemKey !== null) {
                $request->headers->set(IdempotencyMiddleware::HEADER, $idemKey);
            }

            return $request;
        }
    }
}
