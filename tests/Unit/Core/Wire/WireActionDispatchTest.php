<?php

declare(strict_types = 1);

/** Helpers are stubbed per namespace: FluteTestCase boots no container. */

namespace Flute\Core\Support {
    use Symfony\Component\HttpFoundation\JsonResponse;

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $id = null): object
        {
            // Stubbed request reports JSON, so error() takes the json() branch.
            return new class() {
                public function expectsJson(): bool
                {
                    return true;
                }

                public function isAjax(): bool
                {
                    return true;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\json')) {
        function json($data, int $status = 200, array $headers = [], bool $json = false): JsonResponse
        {
            return new JsonResponse($data, $status, $headers, $json);
        }
    }
}

namespace Flute\Core\Wire\Controllers {
    use Symfony\Component\HttpFoundation\Response;

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\flash')) {
        function flash(): object
        {
            return new class() {
                public function add(string $type, string $message): void
                {
                    \Flute\Tests\Unit\Core\Wire\WireActionDispatchTest::$flashed[] = [$type, $message];
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\redirect')) {
        function redirect(?string $to = null, int $status = 302): object
        {
            return new class($to ?? '', $status) extends Response {
                public function __construct(string $to, int $status)
                {
                    parent::__construct('', $status, ['Location' => $to]);
                }

                public function back(int $status = 302): Response
                {
                    return new Response('', $status, ['Location' => '/came-from']);
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\response')) {
        function response(): object
        {
            return new class() {
                public function make(string $content = '', int $status = 200, array $headers = []): Response
                {
                    return new Response($content, $status, $headers);
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $id = null): object
        {
            return new class() {
                public function method(): string
                {
                    return 'password';
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Wire {
    use Flute\Admin\UI\Action\ActionDescriptor;
    use Flute\Admin\UI\Action\ActionRegistry;
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Exceptions\ElevationRequiredException;
    use Flute\Core\Router\Annotations\Route;
    use Flute\Core\Wire\Contracts\WireSurface;
    use Flute\Core\Wire\Controllers\WireActionController;
    use Flute\Core\Wire\WireEngine;
    use Flute\Core\Wire\WireRegistry;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;
    use Symfony\Component\HttpFoundation\Response;

    final class FakeWireSurface implements WireSurface
    {
        public function __construct(
            private bool $authorized = true,
        ) {
        }

        public function id(): string
        {
            return 'profile.notifications';
        }

        public function authorize(PageContext $context): bool
        {
            return $this->authorized;
        }

        public function actions(PageContext $context): ActionRegistry
        {
            return (new ActionRegistry())
                ->register(ActionDescriptor::make('save')->handler(
                    static fn(PageContext $ctx) => ActionResult::make()->toast('Saved')->reload('prefs'),
                ))
                ->register(ActionDescriptor::make('pay')->handler(
                    static fn(PageContext $ctx) => ActionResult::make()->toast('Paid')->location('/receipt'),
                ))
                ->register(ActionDescriptor::make(
                    'typo',
                )->handler(static fn(PageContext $ctx) => ActionResult::make()->validationErrors(['name' => [
                    'Too short',
                ]])))
                ->register(ActionDescriptor::make('thread')->handler(
                    static fn(PageContext $ctx) => ActionResult::make()
                        ->replace('#thread', str_repeat('<p>Ответ в ветке</p>', 8000))
                        ->location('/next'),
                ))
                ->register(ActionDescriptor::make('wipe')->handler(
                    static fn(PageContext $ctx) => throw new ElevationRequiredException('Confirm', 'wiping the list'),
                ));
        }

        public function renderFragment(string $fragmentId, PageContext $context): ?string
        {
            return $fragmentId === 'prefs' ? '<div>prefs</div>' : null;
        }
    }

    final class WireActionDispatchTest extends FluteTestCase
    {
        private function controller(WireSurface $surface): WireActionController
        {
            $registry = ( new WireRegistry() )->register($surface);

            return new WireActionController($registry);
        }

        public function test_dispatch_route_is_bound_to_web_middleware_for_csrf_and_throttle(): void
        {
            $method = new ReflectionMethod(WireActionController::class, 'dispatch');
            $attributes = $method->getAttributes(Route::class);

            self::assertNotEmpty($attributes, 'dispatch() must declare a #[Route].');

            $route = $attributes[0]->newInstance();

            self::assertContains('POST', $route->getMethods());
            self::assertSame('/wire', $route->getUri());

            // `web` is ['csrf','throttle']: CSRF and rate limiting apply as on any public POST.
            self::assertContains('web', (array) $route->getMiddleware());
        }

        public function test_known_surface_action_serializes_into_hx_trigger_fragment(): void
        {
            $context = PageContext::permissive(['_surface' => 'profile.notifications', '_action' => 'save']);

            $response = $this->controller(new FakeWireSurface())->handle($context);

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());

            $trigger = $response->headers->get('HX-Trigger');
            self::assertNotNull($trigger, 'A successful action must emit an HX-Trigger fragment.');

            $decoded = json_decode((string) $trigger, true);
            self::assertArrayHasKey('flute:toast', $decoded);
            self::assertSame('Saved', $decoded['flute:toast']['message']);
            self::assertArrayHasKey('flute:component.reload', $decoded);
            self::assertSame('prefs', $decoded['flute:component.reload']['id']);
        }

        public function test_a_fragment_too_big_for_a_header_travels_in_the_body_of_a_client_that_reads_it(): void
        {
            $context = PageContext::permissive(['_surface' => 'profile.notifications', '_action' => 'thread']);

            $response = $this->controller(new FakeWireSurface())->handle($context, bodyAccepted: true);

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            self::assertNull($response->headers->get('HX-Trigger'));
            self::assertSame('body', $response->headers->get('X-Wire-Events'));
            self::assertSame('none', $response->headers->get('HX-Reswap'));
            self::assertSame('/next', $response->headers->get('HX-Location'));
            self::assertLessThan(1024, strlen((string) $response->headers));

            $html = json_decode((string) $response->getContent(), true)['flute:component.replace']['html'];
            self::assertGreaterThan(200 * 1024, strlen($html));
            self::assertSame(str_repeat('<p>Ответ в ветке</p>', 8000), $html);
        }

        public function test_events_that_fill_a_default_nginx_buffer_together_with_the_other_headers_go_to_the_body(): void
        {
            $result = ActionResult::make()->event('studio:content.state', ['blocks' => str_repeat('b', 2000)]);

            [$body, $headers] = WireEngine::answer($result, true);

            self::assertArrayNotHasKey('HX-Trigger', $headers);
            self::assertSame('body', $headers[WireEngine::EVENTS_HEADER]);
            self::assertStringContainsString('studio:content.state', $body);
        }

        public function test_a_client_that_reads_headers_only_and_a_small_answer_keep_the_header(): void
        {
            $big = PageContext::permissive(['_surface' => 'profile.notifications', '_action' => 'thread']);
            $old = $this->controller(new FakeWireSurface())->handle($big);
            self::assertSame('', (string) $old->getContent());
            self::assertGreaterThan(200 * 1024, strlen((string) $old->headers->get('HX-Trigger')));

            $small = PageContext::permissive(['_surface' => 'profile.notifications', '_action' => 'save']);
            $kept = $this->controller(new FakeWireSurface())->handle($small, bodyAccepted: true);
            self::assertSame('', (string) $kept->getContent());
            self::assertNotNull($kept->headers->get('HX-Trigger'));
            self::assertNull($kept->headers->get('X-Wire-Events'));
        }

        public function test_a_refusal_that_asks_for_the_login_says_what_for(): void
        {
            $context = PageContext::permissive(['_surface' => 'profile.notifications', '_action' => 'wipe']);

            $response = $this->controller(new FakeWireSurface())->handle($context);

            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
            self::assertSame('password', $response->headers->get('X-Elevation-Required'));
            self::assertSame('wiping the list', rawurldecode((string) $response->headers->get('X-Elevation-Reason')));
        }

        /** @var list<array{string, string}> */
        public static array $flashed = [];

        /**
         * @return array{int, ?string, list<array{string, string}>}
         */
        private function posted(array $input, bool $authorized = true): array
        {
            self::$flashed = [];
            $response = $this->controller(new FakeWireSurface($authorized))->handle(
                PageContext::permissive($input),
                true,
            );

            return [$response->getStatusCode(), $response->headers->get('Location'), self::$flashed];
        }

        public function test_a_form_posted_without_script_is_sent_back_with_the_message(): void
        {
            $surface = ['_surface' => 'profile.notifications'];

            self::assertSame(
                [Response::HTTP_SEE_OTHER, '/came-from', [['success', 'Saved']]],
                $this->posted($surface + ['_action' => 'save']),
            );
            self::assertSame(
                [Response::HTTP_SEE_OTHER, '/receipt', [['success', 'Paid']]],
                $this->posted($surface + ['_action' => 'pay']),
                'an action that navigates sends the browser there',
            );
            self::assertSame(
                [Response::HTTP_SEE_OTHER, '/came-from', [['error', 'Too short']]],
                $this->posted($surface + ['_action' => 'typo']),
            );
            self::assertSame(
                [Response::HTTP_SEE_OTHER, '/came-from', [['error', 'Confirm']]],
                $this->posted($surface + ['_action' => 'wipe']),
                'a login confirmation cannot be asked without script: the reason is shown',
            );
            self::assertSame(
                [Response::HTTP_SEE_OTHER, '/came-from', [['error', 'def.permission_denied']]],
                $this->posted($surface + ['_action' => 'save'], false),
            );
        }

        public function test_unknown_surface_is_rejected_as_not_found(): void
        {
            $context = PageContext::permissive(['_surface' => 'does.not.exist', '_action' => 'save']);

            $response = $this->controller(new FakeWireSurface())->handle($context);

            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
            self::assertNull($response->headers->get('HX-Trigger'));
        }

        public function test_unauthorized_surface_is_rejected_as_forbidden(): void
        {
            $context = PageContext::permissive(['_surface' => 'profile.notifications', '_action' => 'save']);

            $response = $this->controller(new FakeWireSurface(authorized: false))->handle($context);

            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        }

        public function test_missing_action_name_is_rejected(): void
        {
            $context = PageContext::permissive(['_surface' => 'profile.notifications']);

            $response = $this->controller(new FakeWireSurface())->handle($context);

            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        }

        public function test_wire_config_has_no_public_native_gate(): void
        {
            $config = self::loadConfigWithoutEnv('config/wire.php', 'WIRE_PUBLIC_NATIVE');

            self::assertIsArray($config);
            self::assertArrayNotHasKey('public_native', $config);
        }
    }
}
