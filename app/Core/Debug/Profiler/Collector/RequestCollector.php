<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Router\Contracts\RouterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Request/Response panel.
 *
 * Captures GET/POST, request+response headers, cookies, session, content-type,
 * status and the matched route/controller. Sensitive values are masked.
 */
final class RequestCollector extends AbstractDataCollector
{
    private const SENSITIVE = '/pass|secret|token|key|auth|csrf|cookie|sess|hash|salt|otp|pin/i';

    public function collect(Request $request, Response $response): void
    {
        $route = $this->matchedRoute();

        $this->setData([
            'method' => $request->getMethod(),
            'url' => $request->getRequestUri(),
            'status' => $response->getStatusCode(),
            'status_text' => Response::$statusTexts[$response->getStatusCode()] ?? '',
            'content_type' => (string) $response->headers->get('Content-Type', ''),
            'format' => (string) ( $request->getRequestFormat('') ?? '' ),
            'route' => $route['name'],
            'controller' => $route['controller'],
            'route_methods' => $route['methods'],
            'get' => $this->mask($request->query->all()),
            'post' => $this->mask($request->request->all()),
            'request_headers' => $this->headers($request->headers->all()),
            'response_headers' => $this->headers($response->headers->all()),
            'cookies' => $this->mask($request->cookies->all()),
            'session' => $this->sessionData(),
            'server' => $this->mask($this->serverSubset($request)),
        ]);
    }

    public function getName(): string
    {
        return 'request';
    }

    public function getToolbarSegment(): ?string
    {
        $method = strtoupper((string) $this->get('method'));

        return trim($method . ' ' . $this->getInt('status'));
    }

    public function getStatus(): string
    {
        $code = $this->getInt('status');
        if ($code >= 500) {
            return 'error';
        }
        if ($code >= 400) {
            return 'warning';
        }

        return 'success';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<rect x="4" y="4" width="16" height="16" rx="1"></rect>'
            . '<line x1="4" y1="8" x2="20" y2="8"></line><line x1="8" y1="4" x2="8" y2="8"></line></svg>'
        );
    }

    /** @return array{name:string,controller:string,methods:array<int,string>} */
    private function matchedRoute(): array
    {
        try {
            $router = function_exists('app') ? app(RouterInterface::class) : null;
            $route = $router?->getCurrentRoute();
            if ($route === null) {
                return ['name' => '', 'controller' => '', 'methods' => []];
            }

            $action = $route->getAction();
            $controller = match (true) {
                is_string($action) => $action,
                is_array($action) => implode('::', array_map(static fn($p) => is_object($p)
                    ? $p::class
                    : (string) $p, $action)),
                $action instanceof \Closure => 'Closure',
                default => '',
            };

            return [
                'name' => (string) ( $route->getName() ?? '' ),
                'controller' => $controller,
                'methods' => array_map('strval', $route->getMethods()),
            ];
        } catch (\Throwable) {
            return ['name' => '', 'controller' => '', 'methods' => []];
        }
    }

    /**
     * @param array<string,array<int,mixed>|string> $headers
     * @return array<string,string>
     */
    private function headers(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $flat = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
            $out[ucwords((string) $name, '-')] = $this->isSensitive((string) $name) ? '••••••' : $flat;
        }
        ksort($out);

        return $out;
    }

    /**
     * @param array<int|string,mixed> $data
     * @return array<int|string,string>
     */
    private function mask(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $val = is_scalar($v)
                ? (string) $v
                : ( json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '' );
            $out[$k] = $this->isSensitive((string) $k)
                ? '••••••'
                : ( mb_strlen($val) > 400 ? mb_substr($val, 0, 400) . '…' : $val );
        }

        return $out;
    }

    /** @return array<int|string,string> */
    private function sessionData(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION)) {
            return [];
        }

        return $this->mask($_SESSION);
    }

    /** @return array<string,string> */
    private function serverSubset(Request $request): array
    {
        $keys = [
            'SERVER_PROTOCOL',
            'REQUEST_SCHEME',
            'HTTPS',
            'HTTP_HOST',
            'SERVER_NAME',
            'SERVER_PORT',
            'REMOTE_ADDR',
            'CONTENT_TYPE',
            'CONTENT_LENGTH',
            'SERVER_SOFTWARE',
        ];
        $out = [];
        foreach ($keys as $k) {
            $v = $request->server->get($k);
            if ($v !== null) {
                $out[$k] = (string) $v;
            }
        }

        return $out;
    }

    private function isSensitive(string $key): bool
    {
        return (bool) preg_match(self::SENSITIVE, $key);
    }
}
