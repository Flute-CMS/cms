<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Controllers\HealthController;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Annotations\Route as RouteAttribute;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

/** Health endpoints contract, exercised against the real booted application. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HealthEndpointsIntegrationTest extends IntegrationTestCase
{
    public function test_live_route_is_registered_and_returns_static_ok(): void
    {
        $app = $this->bootApp('/health/live');

        $router = $app->get(RouterInterface::class);

        self::assertTrue(
            $router->hasRoute('/health/live', 'GET'),
            '/health/live must be registered by SystemHealthServiceProvider.',
        );

        // Dispatch rebuilds the route from these defaults: they are what disarms maintenance, throttle and ban.check for the liveness probe.
        self::assertSame(
            ['maintenance', 'throttle', 'ban.check'],
            $router->getRoutes()->get('health.live')?->getDefault('_excluded_middleware'),
            '/health/live must carry its middleware exclusions through the route defaults.',
        );

        $response = ( new HealthController() )->live();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok'], json_decode((string) $response->getContent(), true));
    }

    public function test_the_container_probe_answers_without_a_body_and_stays_open_in_maintenance(): void
    {
        $app = $this->bootApp('/health/app');
        $router = $app->get(RouterInterface::class);

        self::assertTrue($router->hasRoute('/health/app', 'GET'));
        self::assertSame(
            ['maintenance', 'throttle', 'ban.check'],
            $router->getRoutes()->get('health.app')?->getDefault('_excluded_middleware'),
            'A site in maintenance or a throttled address must not turn the container unhealthy.',
        );

        $response = ( new HealthController() )->app();

        self::assertSame(204, $response->getStatusCode(), 'The database answers and storage/ is writable here.');
        self::assertSame('', (string) $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_ready_reports_ok_with_real_database_and_cache(): void
    {
        $app = $this->bootApp('/health/ready');

        self::assertTrue($app->get(RouterInterface::class)->hasRoute('/health/ready', 'GET'));

        $response = ( new HealthController() )->ready(FluteRequest::create('/health/ready'));

        self::assertSame(
            200,
            $response->getStatusCode(),
            'Real MySQL + cache are up inside the container, so ready must be 200.',
        );

        $body = json_decode((string) $response->getContent(), true);

        self::assertIsArray($body);
        self::assertSame('ok', $body['status']);
        self::assertSame('ok', $body['checks']['database']);
        self::assertSame('ok', $body['checks']['cache']);
        self::assertContains($body['checks']['compiled'], ['ok', 'missing'], 'Compiled artifacts are a soft check.');
        self::assertIsBool($body['degraded']);
        self::assertSame(
            $body['checks']['compiled'] !== 'ok',
            $body['degraded'],
            'With DB/cache green, degraded must mirror the compiled-artifacts soft check.',
        );
        self::assertArrayNotHasKey(
            'version',
            $body,
            'Unauthenticated probes must not disclose the CMS version — /health/deep reports it.',
        );
    }

    public function test_deep_requires_admin_permission_and_reports_queue_outbox_storage(): void
    {
        $app = $this->bootApp('/health/deep');

        self::assertTrue($app->get(RouterInterface::class)->hasRoute('/health/deep', 'GET'));

        $attributes = ( new ReflectionMethod(HealthController::class, 'deep') )->getAttributes(RouteAttribute::class);

        self::assertCount(1, $attributes, '/health/deep must be declared via the #[Route] attribute.');
        self::assertContains(
            'can:admin',
            $attributes[0]->newInstance()->getMiddleware(),
            '/health/deep must reuse the admin permission middleware pattern.',
        );

        // The probes of whatever modules are installed are not this test's: one that fails takes the answer to 503.
        $app->bind(SurfaceRegistry::class, new SurfaceRegistry());

        // Direct method call (bypasses middleware) to assert the payload contract.
        $response = ( new HealthController() )->deep(FluteRequest::create('/health/deep'));

        self::assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getContent(), true);

        self::assertIsArray($body);
        self::assertSame('ok', $body['status']);
        self::assertSame('ok', $body['checks']['database']);
        self::assertSame('ok', $body['checks']['cache']);
        self::assertSame('ok', $body['checks']['storage'], 'storage/app must be writable inside the container.');
        self::assertIsInt($body['queue']['pending_jobs']);
        self::assertGreaterThanOrEqual(0, $body['queue']['pending_jobs']);
        self::assertArrayHasKey('oldest_undispatched_age_seconds', $body['outbox']);

        $lag = $body['outbox']['oldest_undispatched_age_seconds'];
        self::assertTrue($lag === null || is_int($lag) && $lag >= 0);

        $steam = $body['external_api']['steam'] ?? null;
        self::assertIsArray($steam, 'The Steam budget must be visible to an operator.');
        self::assertSame(90000, $steam['budget']['limit']);
        self::assertGreaterThanOrEqual(0, $steam['budget']['used']);
        self::assertSame('closed', $steam['breaker']);
        $answers = $steam['answers_this_hour'];
        self::assertEqualsWithDelta(
            array_sum($answers) > 0 ? $answers['stale'] / array_sum($answers) : 0.0,
            (float) $steam['stale_share'],
            0.0005,
        );
        self::assertArrayHasKey('steam_community', $body['external_api']);
        self::assertSame([], steam()->playerBans(['not-a-steam-id']), 'The container builds the Steam client.');
        self::assertSame(21600, config('steam.ttl.bans'));
    }

    public function test_deep_reports_module_probes_and_only_a_failed_one_degrades_it(): void
    {
        $app = $this->bootApp('/health/deep');
        $surfaces = new SurfaceRegistry();
        $app->bind(SurfaceRegistry::class, $surfaces);

        $deep = static fn(): array => [
            ( $response = ( new HealthController() )->deep(FluteRequest::create('/health/deep')) )->getStatusCode(),
            json_decode((string) $response->getContent(), true),
        ];

        [$status, $body] = $deep();
        self::assertSame(200, $status);
        self::assertSame([], $body['probes'], 'no module, no probes');

        $surfaces->add(SurfaceKeys::HEALTH_PROBE, new HealthEndpointsProbe('unit_demo.ok', HealthResult::ok()));
        $surfaces->add(
            SurfaceKeys::HEALTH_PROBE,
            new HealthEndpointsProbe('unit_demo.slow', HealthResult::warn('Queue is growing', ['depth' => 120])),
        );
        $surfaces->add(SurfaceKeys::HEALTH_PROBE, new \stdClass());

        [$status, $body] = $deep();
        self::assertSame(200, $status, 'a warning does not take the site out of rotation');
        self::assertSame('ok', $body['status']);
        self::assertSame(
            ['status' => 'warn', 'message' => 'Queue is growing', 'details' => []],
            $body['probes']['unit_demo.slow'],
            'details are for whoever may open Diagnostics',
        );
        self::assertSame('ok', $body['probes']['unit_demo.ok']['status']);

        $surfaces->add(SurfaceKeys::HEALTH_PROBE, new HealthEndpointsProbe('unit_demo.broken', null));

        [$status, $body] = $deep();
        self::assertSame(503, $status);
        self::assertSame('degraded', $body['status']);
        self::assertSame('fail', $body['probes']['unit_demo.broken']['status']);
        self::assertStringNotContainsString(
            'secret',
            (string) json_encode($body['probes']),
            'an exception text is not shown',
        );
        self::assertSame('ok', $body['probes']['unit_demo.ok']['status'], 'the others are still reported');
        self::assertSame('ok', $body['checks']['database']);
    }

    public function test_deep_shows_probe_details_to_whoever_may_open_diagnostics(): void
    {
        $app = $this->bootApp('/health/deep');
        $app->get(DatabaseConnection::class)->getOrm();
        $surfaces = new SurfaceRegistry();
        $app->bind(SurfaceRegistry::class, $surfaces);
        $surfaces->add(
            SurfaceKeys::HEALTH_PROBE,
            new HealthEndpointsProbe('unit_demo.slow', HealthResult::warn('Queue is growing', ['depth' => 120])),
        );

        $permission = Permission::query()->where(['name' => 'admin.boss'])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);
        $role = new Role();
        $role->name = 'phpunit_health_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();
        $user = new User();
        $user->name = 'PHPUnit Health Admin';
        $user->email = 'phpunit_health_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        try {
            user()->clearCurrentUser();
            user()->setCurrentUser($user);
            $response = ( new HealthController() )->deep(FluteRequest::create('/health/deep'));
            $body = json_decode((string) $response->getContent(), true);

            self::assertSame(['depth' => 120], $body['probes']['unit_demo.slow']['details']);
        } finally {
            user()->clearCurrentUser();
            $user->delete();
            $role->delete();
        }
    }
}
