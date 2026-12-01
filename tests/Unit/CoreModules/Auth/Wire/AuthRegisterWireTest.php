<?php

declare(strict_types = 1);

/*
 * Register and social-supplement wire surfaces. Invariants: web middleware on /wire, registry allow-list only,
 * unknown action → 404.
 */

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
}

/* Helpers stay unstubbed here: namespaced function definitions are process-global and would clash with PasswordResetSurfaceTest. */
namespace Flute\Tests\Unit\CoreModules\Auth\Wire {
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Modules\Auth\Wire\RegisterSurface;
    use Flute\Core\Modules\Auth\Wire\SocialSupplementSurface;
    use Flute\Core\Router\Annotations\Route;
    use Flute\Core\Wire\Controllers\WireActionController;
    use Flute\Core\Wire\WireRegistry;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;
    use Symfony\Component\HttpFoundation\Response;

    final class AuthRegisterWireTest extends FluteTestCase
    {
        private function registry(): WireRegistry
        {
            return (new WireRegistry())
                ->register(new RegisterSurface())
                ->register(new SocialSupplementSurface());
        }

        private function controller(): WireActionController
        {
            return new WireActionController($this->registry());
        }

        public function test_surface_ids_are_the_expected_allow_list_keys(): void
        {
            self::assertSame('auth.register', RegisterSurface::ID);
            self::assertSame('auth.social-supplement', SocialSupplementSurface::ID);

            $registry = $this->registry();
            self::assertTrue($registry->has('auth.register'));
            self::assertTrue($registry->has('auth.social-supplement'));
        }

        public function test_register_surface_exposes_only_the_register_action(): void
        {
            $ctx = PageContext::permissive();
            $actions = ( new RegisterSurface() )->actions($ctx);

            self::assertTrue($actions->has('register'));
            self::assertFalse($actions->has('login'));
            self::assertFalse($actions->has('complete'));
            self::assertCount(1, $actions->all());
        }

        public function test_social_surface_exposes_only_the_complete_action(): void
        {
            $ctx = PageContext::permissive();
            $actions = ( new SocialSupplementSurface() )->actions($ctx);

            self::assertTrue($actions->has('complete'));
            self::assertFalse($actions->has('register'));
            self::assertCount(1, $actions->all());
        }

        public function test_dispatch_route_is_bound_to_web_middleware_for_csrf_and_throttle(): void
        {
            $method = new ReflectionMethod(WireActionController::class, 'dispatch');
            $attributes = $method->getAttributes(Route::class);
            self::assertNotEmpty($attributes);

            $route = $attributes[0]->newInstance();
            self::assertContains('POST', $route->getMethods());
            self::assertSame('/wire', $route->getUri());
            // `web` is ['csrf','throttle']: the register surface is reachable only through this transport.
            self::assertContains('web', (array) $route->getMiddleware());
        }

        public function test_unknown_action_on_register_surface_is_rejected(): void
        {
            $ctx = PageContext::permissive(['_surface' => 'auth.register', '_action' => 'wipeDatabase']);
            $response = $this->controller()->handle($ctx);

            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        }

        public function test_unknown_surface_is_rejected(): void
        {
            $ctx = PageContext::permissive(['_surface' => 'auth.not-a-surface', '_action' => 'register']);
            $response = $this->controller()->handle($ctx);

            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        }

        public function test_both_surfaces_authorize_public_unauthenticated_access(): void
        {
            $ctx = PageContext::permissive();
            self::assertTrue(( new RegisterSurface() )->authorize($ctx));
            self::assertTrue(( new SocialSupplementSurface() )->authorize($ctx));
        }

        public function test_auth_wire_provider_registers_surfaces_unconditionally(): void
        {
            $src = file_get_contents(self::projectPath('app/Core/Modules/Auth/Providers/AuthWireServiceProvider.php'));

            self::assertIsString($src);
            // Surfaces must always register or POST /wire 404s.
            self::assertStringContainsString('RegisterSurface::ID, RegisterSurface::class', $src);
            self::assertStringContainsString('SocialSupplementSurface::ID, SocialSupplementSurface::class', $src);
            self::assertStringNotContainsString("config('wire.public_native', false)", $src);
        }

        public function test_wire_config_has_no_public_native_gate(): void
        {
            $config = self::loadConfigWithoutEnv('config/wire.php', 'WIRE_PUBLIC_NATIVE');
            self::assertIsArray($config);
            self::assertArrayNotHasKey('public_native', $config);
        }
    }
}
