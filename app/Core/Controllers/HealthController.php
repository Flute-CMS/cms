<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Health endpoints.
 *
 * /health/live is registered by SystemHealthServiceProvider: it must skip the default middleware group.
 */
final class HealthController extends BaseController
{
    #[Route(uri: '/health', methods: ['GET', 'HEAD'], name: 'health')]
    public function __invoke(FluteRequest $request): JsonResponse
    {
        $checks = [
            'app' => 'ok',
            'database' => $this->databaseOk(),
            'cache' => $this->cacheOk(),
        ];

        $healthy = !in_array('fail', $checks, true);

        return json(
            [
                'status' => $healthy ? 'ok' : 'degraded',
                'checks' => $checks,
            ],
            $healthy ? 200 : 503,
        );
    }

    /**
     * Liveness: touches no database, cache or session, so it stays green when dependencies are down.
     */
    public function live(): JsonResponse
    {
        return $this->json(['status' => 'ok']);
    }

    /**
     * What a container healthcheck asks: the application booted, the database answers, storage/ takes writes.
     * No body and no session; open in maintenance. The cache is left out: a lost cache server must not mark the web container unhealthy.
     */
    #[Route(
        uri: '/health/app',
        methods: ['GET', 'HEAD'],
        name: 'health.app',
        withoutMiddleware: ['maintenance', 'throttle', 'ban.check'],
    )]
    public function app(): Response
    {
        $healthy =
            $this->databaseOk() === 'ok'
            && is_writable(storage_path())
            && is_writable(storage_path('app'))
            && is_writable(storage_path('logs'));

        return new Response('', $healthy ? 204 : 503, ['Cache-Control' => 'no-store']);
    }

    /**
     * Readiness: DB ping and cache roundtrip are hard requirements (503 on failure); missing optimize artifacts only set degraded:true.
     */
    #[Route(uri: '/health/ready', methods: ['GET', 'HEAD'], name: 'health.ready')]
    public function ready(FluteRequest $request): JsonResponse
    {
        $checks = [
            'app' => 'ok',
            'database' => $this->databaseOk(),
            'cache' => $this->cacheOk(),
            'compiled' => $this->compiledArtifactsPresent() ? 'ok' : 'missing',
        ];

        $healthy = $checks['database'] === 'ok' && $checks['cache'] === 'ok';

        return json(
            [
                'status' => $healthy ? 'ok' : 'degraded',
                'degraded' => !$healthy || $checks['compiled'] !== 'ok',
                // No version here: live/ready are unauthenticated; /health/deep reports it.
                'checks' => $checks,
            ],
            $healthy ? 200 : 503,
        );
    }

    /**
     * Operator diagnostics: queue depth, outbox lag and storage writability on top of the basic checks.
     */
    #[Route(uri: '/health/deep', methods: ['GET', 'HEAD'], name: 'health.deep', middleware: ['can:admin'])]
    public function deep(FluteRequest $request): JsonResponse
    {
        $checks = [
            'app' => 'ok',
            'database' => $this->databaseOk(),
            'cache' => $this->cacheOk(),
            'storage' => $this->storageWritable() ? 'ok' : 'fail',
        ];

        $probes = $this->probes();

        $healthy =
            !in_array('fail', $checks, true) && !in_array(HealthResult::FAIL, array_column($probes, 'status'), true);

        return json(
            [
                'status' => $healthy ? 'ok' : 'degraded',
                'checks' => $checks,
                'probes' => $probes,
                'queue' => [
                    'pending_jobs' => $this->queueDepth(),
                ],
                'outbox' => [
                    'oldest_undispatched_age_seconds' => $this->outboxLagSeconds(),
                ],
                'modules' => [
                    'degraded' => ModuleRegister::getDegradedModules(),
                ],
                'external_api' => $this->externalApi(),
                'version' => app()->getVersion(),
            ],
            $healthy ? 200 : 503,
        );
    }

    /**
     * A probe that throws counts as a failed probe, never as a failed endpoint.
     * @return array<string, array{status: string, message: string, details: array<string, scalar|null>}>
     */
    private function probes(): array
    {
        $report = [];
        // Details carry server paths, commands and installation ids: the Diagnostics gate, not the `/health/deep` one.
        $withDetails = user()->can('admin.boss');

        try {
            $probes = app(SurfaceRegistry::class)->providersAs(SurfaceKeys::HEALTH_PROBE, HealthProbe::class);
        } catch (Throwable) {
            return [];
        }

        foreach ($probes as $probe) {
            $key = $probe::class;

            try {
                $key = $probe->key();
                $result = $probe->check();
            } catch (Throwable $e) {
                logs()->warning('health.probe_failed[' . $key . ']: ' . $e->getMessage());
                $result = HealthResult::fail('The check itself failed.');
            }

            $report[$key] = [
                'status' => $result->status,
                'message' => $result->message,
                'details' => $withDetails ? $result->details : [],
            ];
        }

        return $report;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function externalApi(): array
    {
        try {
            $api = app(ExternalApi::class);
            $api->flushStats();
            $report = [];

            foreach (app(ExternalApiRegistry::class)->services() as $service) {
                $answers = $api->stats($service);
                $total = array_sum($answers);

                $report[$service] = [
                    'budget' => $api->budget($service),
                    'breaker' => $api->breakerState($service),
                    'answers_this_hour' => $answers,
                    'stale_share' => $total > 0 ? round($answers['stale'] / $total, 3) : 0.0,
                ];
            }

            return $report;
        } catch (Throwable) {
            return [];
        }
    }

    private function databaseOk(): string
    {
        try {
            db()->query('SELECT 1')->fetch();

            return 'ok';
        } catch (\Throwable) {
            return 'fail';
        }
    }

    private function cacheOk(): string
    {
        try {
            $key = 'health.ping.' . bin2hex(random_bytes(4));
            cache()->set($key, '1', 5);
            $ok = cache()->get($key) === '1';
            cache()->delete($key);

            return $ok ? 'ok' : 'fail';
        } catch (\Throwable) {
            return 'fail';
        }
    }

    private function compiledArtifactsPresent(): bool
    {
        return (
            is_file(CompiledPaths::config())
            && is_file(CompiledPaths::listeners())
            && is_file(CompiledPaths::providers())
        );
    }

    private function storageWritable(): bool
    {
        try {
            $probe = storage_path('app' . DIRECTORY_SEPARATOR . '.health-write-' . bin2hex(random_bytes(4)));

            if (file_put_contents($probe, '1') === false) {
                return false;
            }

            @unlink($probe);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Counts pending and in-flight rows: done jobs are deleted inline and exhausted ones move to dead_letter_jobs.
     */
    private function queueDepth(): ?int
    {
        try {
            return db()->select()->from('queue_jobs')->where('reserved_at', null)->count();
        } catch (\Throwable) {
            return null;
        }
    }

    private function outboxLagSeconds(): ?int
    {
        try {
            $oldest = db()->select()->from('outbox_events')->where('dispatched_at', null)->min('created_at');

            if (empty($oldest)) {
                return null;
            }

            return max(0, time() - ( new \DateTimeImmutable((string) $oldest) )->getTimestamp());
        } catch (\Throwable) {
            return null;
        }
    }
}
