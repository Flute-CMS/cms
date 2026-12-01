<?php

declare(strict_types = 1);

/*
 * Profile finance table surfaces: web middleware, auth-only authorize, setPage only, unknown fragment → null.
 */

namespace Flute\Tests\Unit\CoreModules\Profile {
    use Flute\Admin\UI\Action\ActionExecutor;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Modules\Profile\Wire\BalanceHistorySurface;
    use Flute\Core\Modules\Profile\Wire\PaymentsSurface;
    use Flute\Core\Router\Annotations\Route;
    use Flute\Core\Wire\Controllers\WireActionController;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;
    use ReflectionMethod;

    final class ProfileTableSurfaceTest extends FluteTestCase
    {
        /**
         * @return array<string, array{0: BalanceHistorySurface|PaymentsSurface, 1: string}>
         */
        public static function surfaceProvider(): array
        {
            return [
                'balance-history' => [new BalanceHistorySurface(), 'profile.balance-history'],
                'payments' => [new PaymentsSurface(), 'profile.payments'],
            ];
        }

        #[DataProvider('surfaceProvider')]
        public function test_surface_id_and_fragment_id_match(object $surface, string $expectedId): void
        {
            self::assertSame($expectedId, $surface->id());
            self::assertSame($expectedId, $surface->fragmentId(), 'Fragment id mirrors the surface id.');
        }

        #[DataProvider('surfaceProvider')]
        public function test_dispatch_route_is_csrf_and_throttle_protected(object $surface, string $id): void
        {
            // Dispatched by the shared WireActionController, whose /wire route runs the web group (CSRF, throttle).
            $method = new ReflectionMethod(WireActionController::class, 'dispatch');
            $route = $method->getAttributes(Route::class)[0]->newInstance();

            self::assertContains('POST', $route->getMethods());
            self::assertSame('/wire', $route->getUri());
            self::assertContains('web', (array) $route->getMiddleware());
        }

        /**
         * An anonymous request must be rejected: the unit harness's user() reports a guest session.
         */
        #[DataProvider('surfaceProvider')]
        public function test_authorize_rejects_anonymous_session(object $surface, string $id): void
        {
            self::assertFalse(
                $surface->authorize(PageContext::permissive()),
                'An anonymous request must never reach the surface.',
            );
        }

        #[DataProvider('surfaceProvider')]
        public function test_only_set_page_action_is_registered(object $surface, string $id): void
        {
            $registry = $surface->actions(PageContext::permissive());

            self::assertTrue($registry->has('setPage'));
            self::assertNull($registry->get('reload'), 'No undeclared action may exist.');
            self::assertNull($registry->get('render'), 'No undeclared action may exist.');
            self::assertCount(1, $registry->all());
        }

        #[DataProvider('surfaceProvider')]
        public function test_set_page_emits_single_reload_for_own_fragment(object $surface, string $id): void
        {
            $context = PageContext::permissive(['page' => 3]);

            $result = ( new ActionExecutor() )->execute($surface->actions($context), 'setPage', $context);

            self::assertTrue($result->isOk());

            $operations = $result->operations();
            self::assertCount(1, $operations);
            self::assertSame('flute:component.reload', $operations[0]['event']);
            self::assertSame($id, $operations[0]['payload']['id'], 'Reload targets only this surface fragment.');
        }

        #[DataProvider('surfaceProvider')]
        public function test_render_fragment_is_the_allow_list(object $surface, string $id): void
        {
            // Unknown fragment id => null (controller -> 404) without any DB access.
            self::assertNull($surface->renderFragment('not-a-real-fragment', PageContext::permissive()));
            self::assertNull($surface->renderFragment('', PageContext::permissive()));
            self::assertNull($surface->renderFragment($id . '-x', PageContext::permissive()));
        }
    }
}
