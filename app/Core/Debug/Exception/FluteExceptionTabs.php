<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

/**
 * Builds the context tabs as label/count/content triples for the context template.
 */
final class FluteExceptionTabs
{
    /**
     * @param array<string, mixed> $ctx
     */
    public function __construct(
        private readonly FluteExceptionView $view,
        private readonly array $ctx,
    ) {
    }

    /**
     * @return array<string, array{label: string, count: int|null, html: string}>
     */
    public function all(): array
    {
        $req = $this->arr($this->ctx['request'] ?? null);
        $headers = $this->arr($req['headers'] ?? null);
        $session = $this->arr($this->ctx['session'] ?? null);
        $queries = $this->arr($this->ctx['queries'] ?? null);

        return [
            'request' => $this->tab('tab.request', null, $this->requestPane($req)),
            'headers' => $this->tab(
                'tab.headers',
                count($headers),
                $this->view->kv($headers, $this->view->t('headers.empty')),
            ),
            'body' => $this->tab('tab.body', null, $this->bodyPane($req)),
            'session' => $this->tab(
                'tab.session',
                count($session),
                $this->view->kv($session, $this->view->t('session.empty')),
            ),
            'route' => $this->tab('tab.route', null, $this->routePane()),
            'queries' => $this->tab('tab.queries', count($queries), $this->queriesPane($queries)),
            'app' => $this->tab('tab.app', null, $this->appPane()),
        ];
    }

    /**
     * @return array{label: string, count: int|null, html: string}
     */
    private function tab(string $key, ?int $count, string $html): array
    {
        return ['label' => $this->view->t($key), 'count' => $count, 'html' => $html];
    }

    /**
     * @param array<string, mixed> $req
     */
    private function requestPane(array $req): string
    {
        $method = strtoupper((string) ( $req['method'] ?? 'GET' ));
        $flags = [];
        if (!empty($req['hx_request'])) {
            $flags[] = 'HTMX' . ( !empty($req['hx_target']) ? ' → ' . (string) $req['hx_target'] : '' );
        }
        if (!empty($req['ajax'])) {
            $flags[] = 'AJAX';
        }

        $html = $this->view->kv(
            [
                $this->view->t('request.method') => $this->view->render('partials/method', ['method' => $method]),
                $this->view->t('request.url') => $req['url'] ?? null,
                $this->view->t('request.ip') => $req['ip'] ?? null,
                $this->view->t('request.user_agent') => $req['user_agent'] ?? null,
                $this->view->t('request.content_type') => $req['content_type'] ?? null,
                $this->view->t('request.flags') => $flags !== [] ? implode(' · ', $flags) : null,
            ],
            $this->view->t('request.empty'),
            [$this->view->t('request.method')],
        );

        $query = $this->arr($req['query'] ?? null);
        $files = $this->arr($req['files'] ?? null);

        if ($query !== []) {
            $html .= $this->sub('request.query') . $this->view->kv($query);
        }
        if ($files !== []) {
            $html .= $this->sub('request.files') . $this->view->kv($files);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $req
     */
    private function bodyPane(array $req): string
    {
        $post = $this->arr($req['post'] ?? null);
        $json = $req['json'] ?? null;
        $raw = $req['raw_body'] ?? null;

        $html = '';
        if ($post !== []) {
            $html .= $this->sub('body.post') . $this->view->kv($post);
        }
        if ($json !== null) {
            $html .= $this->sub('body.json') . $this->pre($this->view->pretty($json));
        }
        if ($post === [] && $json === null && is_string($raw) && $raw !== '') {
            $html .= $this->sub('body.raw') . $this->pre($raw);
        }

        return $html !== '' ? $html : $this->empty('body.empty');
    }

    private function routePane(): string
    {
        $route = $this->arr($this->ctx['route'] ?? null);
        if ($route === []) {
            return $this->empty('route.empty');
        }

        $middleware = $this->arr($route['middleware'] ?? null);
        $methods = $route['methods'] ?? null;

        return $this->view->kv([
            $this->view->t('route.name') => $route['name'] ?? null,
            $this->view->t('route.uri') => $route['uri'] ?? null,
            $this->view->t('route.methods') => is_array($methods) ? implode(', ', $methods) : $methods,
            $this->view->t('route.action') => $route['action'] ?? null,
            $this->view->t('route.middleware') => $middleware !== []
                ? implode("\n", array_map('strval', $middleware))
                : null,
        ], $this->view->t('route.empty'));
    }

    private function queriesPane(array $queries): string
    {
        if ($queries === []) {
            return $this->empty('queries.empty');
        }

        return $this->view->render('partials/queries', ['queries' => $queries]);
    }

    private function appPane(): string
    {
        $env = $this->arr($this->ctx['environment'] ?? null);
        $server = $this->arr($this->ctx['server'] ?? null);
        $metrics = $this->arr($this->ctx['metrics'] ?? null);

        return $this->view->render('partials/app', [
            'groups' => [
                $this->view->t('app.environment') => $this->view->kv([
                    'APP_ENV' => $env['app_env'] ?? null,
                    'APP_URL' => $env['app_url'] ?? null,
                    $this->view->t('app.debug') => isset($env['flute_debug'])
                        ? ( $env['flute_debug'] ? 'true' : 'false' )
                        : null,
                    $this->view->t('app.php') => $env['php'] ?? PHP_VERSION,
                    $this->view->t('app.sapi') => $env['sapi'] ?? null,
                    $this->view->t('app.flute') => $env['flute_version'] ?? null,
                    $this->view->t('app.timezone') => $env['timezone'] ?? null,
                ], $this->view->t('app.empty_env')),
                $this->view->t('app.server') => $this->view->kv([
                    $this->view->t('app.software') => $server['software'] ?? null,
                    $this->view->t('app.os') => $server['os'] ?? null,
                    $this->view->t('app.hostname') => $server['hostname'] ?? null,
                    $this->view->t('app.memory_limit') => $server['memory_limit'] ?? null,
                    $this->view->t('app.max_execution') => isset($server['max_execution_time'])
                        ? $server['max_execution_time'] . 's'
                        : null,
                ], $this->view->t('app.empty_server')),
                $this->view->t('app.performance') => $this->view->kv([
                    $this->view->t('app.duration') => isset($metrics['elapsed_ms'])
                        ? $metrics['elapsed_ms'] . ' ms'
                        : null,
                    $this->view->t('app.peak_memory') => isset($metrics['memory_mb'])
                        ? $metrics['memory_mb'] . ' MB'
                        : null,
                    $this->view->t('app.included_files') => $metrics['included_files'] ?? null,
                    $this->view->t('app.request_id') => $this->ctx['request_id'] ?? null,
                ], $this->view->t('app.empty_metrics')),
            ],
        ]);
    }

    private function sub(string $key): string
    {
        return '<h4 class="fx-sub">' . $this->view->te($key) . '</h4>';
    }

    private function pre(string $value): string
    {
        return '<pre class="fx-pre">' . $this->view->e($value) . '</pre>';
    }

    private function empty(string $key): string
    {
        return '<div class="fx-empty">' . $this->view->te($key) . '</div>';
    }

    /**
     * @return array<array-key, mixed>
     */
    private function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
