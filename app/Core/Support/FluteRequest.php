<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Exception;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\RequestValidateException;
use Flute\Core\Support\Htmx\HtmxRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Nette\Utils\AssertionException;
use Nette\Utils\Validators;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class FluteRequest extends Request
{
    private const PRIVATE_PEER_CIDRS = [
        '127.0.0.1',
        '::1',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        'fc00::/7',
    ];

    private ?HtmxRequest $htmxRequest = null;

    private ?array $jsonInputCache = null;

    public function htmx(): HtmxRequest
    {
        return $this->htmxRequest ??= new HtmxRequest($this->headers);
    }

    public function isBoost(): bool
    {
        return $this->htmx()->isHtmxRequest() && $this->htmx()->isBoosted();
    }

    public function isOnlyHtmx(): bool
    {
        return $this->htmx()->isHtmxRequest() && !$this->htmx()->isBoosted();
    }

    public function isPrefetch(): bool
    {
        return $this->htmx()->isPrefetch();
    }

    public function hasSessionCookie(): bool
    {
        $sessionConfig = (array) config('app.session', []);
        $sessionName = (string) ( $sessionConfig['name'] ?? 'flute_session' );

        return $sessionName !== '' && $this->cookies->has($sessionName);
    }

    public function hasRememberToken(): bool
    {
        return $this->cookies->has('remember_token');
    }

    public function hasAuthenticationCookie(): bool
    {
        return $this->hasSessionCookie() || $this->hasRememberToken();
    }

    public function expectsJson(): bool
    {
        $accept = (string) $this->headers->get('Accept', '');

        return stripos($accept, 'application/json') !== false;
    }

    public function isJson(): bool
    {
        $contentType = (string) $this->headers->get('Content-Type', '');

        return stripos($contentType, 'application/json') === 0;
    }

    public function isAjax(): bool
    {
        return $this->headers->get('X-Requested-With') === 'XMLHttpRequest';
    }

    public function getReferer(): ?string
    {
        return $this->headers->get('Referer');
    }

    public function files(): Collection
    {
        return collect($this->files->all());
    }

    public function user(): ?User
    {
        return user()->getCurrentUser();
    }

    public function getAuthorizationBearerToken(): ?string
    {
        $authorizationHeader = $this->headers->get('Authorization');
        if ($authorizationHeader && preg_match('/^\s*Bearer\s+(.+?)\s*$/i', $authorizationHeader, $matches)) {
            return $matches[1];
        }

        return null;
    }

    public function isMethod(string $method): bool
    {
        return $this->getMethod() === strtoupper($method);
    }

    /**
     * {@inheritdoc}
     *
     * Treats the request as HTTPS when app.url is https, the Host matches it and the peer is private: TLS is terminated upstream.
     */
    public function isSecure(): bool
    {
        if (parent::isSecure()) {
            return true;
        }

        $appUrl = (string) config('app.url', '');
        if ($appUrl === '' || !str_starts_with($appUrl, 'https://')) {
            return false;
        }

        if (!$this->hostMatchesConfiguredAppUrl()) {
            return false;
        }

        return $this->requestArrivedViaPrivateOrLocalInterface();
    }

    public function hasQueryParam(string $key): bool
    {
        return $this->query->has($key);
    }

    public function hasHeader(string $key): bool
    {
        return $this->headers->has($key);
    }

    public function header(string $key, ?string $default = null): ?string
    {
        return $this->headers->get($key, $default);
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        $data = $this->mergeInputLayers($this->attributes->all(), $this->query->all(), $this->request->all());

        if ($this->isJson()) {
            $data = $this->mergeInputLayers($data, $this->jsonInput());
        }

        if ($key === null) {
            return $data;
        }

        return Arr::get($data, $key, $default);
    }

    private function jsonInput(): array
    {
        if ($this->jsonInputCache !== null) {
            return $this->jsonInputCache;
        }

        $decoded = json_decode($this->getContent(), true, 32);

        return $this->jsonInputCache = is_array($decoded) ? $decoded : [];
    }

    private function mergeInputLayers(array ...$layers): array
    {
        $merged = [];

        foreach ($layers as $layer) {
            $merged = $this->mergeInputArrays($merged, $layer);
        }

        return $merged;
    }

    private function mergeInputArrays(array $base, array $override): array
    {
        if ($override === []) {
            return $base;
        }

        if ($base === []) {
            return $override;
        }

        if (array_is_list($base) || array_is_list($override)) {
            return $override;
        }

        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
                $base[$key] = $this->mergeInputArrays($base[$key], $value);

                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    public function all(): array
    {
        return $this->input();
    }

    public function has(string|array ...$keys): bool
    {
        if (count($keys) === 1 && is_array($keys[0])) {
            $keys = $keys[0];
        }

        foreach ($keys as $key) {
            if ($this->input($key) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $keys One or more keys to retrieve, supporting dot notation.
     */
    public function only(...$keys): array
    {
        if (count($keys) === 1 && is_array($keys[0])) {
            $keys = $keys[0];
        }

        $input = $this->input();
        $filtered = [];

        foreach ($keys as $key) {
            $value = Arr::get($input, $key, null);
            Arr::set($filtered, $key, $value);
        }

        return $filtered;
    }

    public function filled(string $key): bool
    {
        $value = $this->input($key);

        return !( $value === null || $value === '' );
    }

    public function session(): SessionInterface
    {
        return $this->getSession();
    }

    /** `0.0.0.0` when the server named no address (CLI, a queue job): matches no allow-list and no visitor. */
    public function ip(): string
    {
        return $this->getClientIp() ?? '0.0.0.0';
    }

    /**
     * @param mixed $keys
     */
    public function except($keys): array
    {
        $keys = is_array($keys) ? $keys : func_get_args();

        $input = $this->input();

        foreach ($keys as $key) {
            $this->forgetInputKey($input, (string) $key);
        }

        return $input;
    }

    private function forgetInputKey(array &$input, string $key): void
    {
        if ($key === '') {
            return;
        }

        $segments = explode('.', $key);
        $current = &$input;

        foreach ($segments as $index => $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return;
            }

            if ($index === array_key_last($segments)) {
                unset($current[$segment]);

                return;
            }

            $current = &$current[$segment];
        }
    }

    public function is(?string $uri = null): bool
    {
        if (is_null($uri)) {
            return false;
        }

        if (is_url($uri)) {
            return $this->getSchemeAndHttpHost() . $this->getPathInfo() === $uri;
        }

        return $this->getPathInfo() === $uri;
    }

    /**
     * @throws Exception
     */
    public function validate(array $rules): array
    {
        $validatedData = [];
        $errors = [];

        foreach ($rules as $field => $ruleSet) {
            $value = $this->input($field);
            foreach (explode('|', $ruleSet) as $rule) {
                try {
                    $this->validateRule($value, $rule);
                } catch (AssertionException $e) {
                    $errors[$field][] = "The {$field} field failed validation for rule {$rule}.";
                }
            }
            if (!isset($errors[$field])) {
                $validatedData[$field] = $value;
            }
        }

        if (count($errors) > 0) {
            throw new RequestValidateException($errors);
        }

        return $validatedData;
    }

    public function __get(string $name): mixed
    {
        return $this->input($name);
    }

    private function hostMatchesConfiguredAppUrl(): bool
    {
        $appUrl = (string) config('app.url', '');
        $expectedHost = parse_url($appUrl, PHP_URL_HOST);
        if (!$expectedHost || !is_string($expectedHost)) {
            return false;
        }

        $host = $this->requestHostForUrlMatch();

        return $host !== null && strcasecmp($host, $expectedHost) === 0;
    }

    private function requestHostForUrlMatch(): ?string
    {
        try {
            return $this->getHost();
        } catch (\Throwable) {
            $raw = (string) $this->headers->get('Host', '');
            if ($raw === '') {
                return null;
            }

            return strtolower((string) preg_replace('/:\d+$/', '', trim($raw)));
        }
    }

    private function requestArrivedViaPrivateOrLocalInterface(): bool
    {
        $remote = (string) $this->server->get('REMOTE_ADDR', '');
        if ($remote === '') {
            return true;
        }

        return IpUtils::checkIp($remote, self::PRIVATE_PEER_CIDRS);
    }

    /**
     * @param mixed $value
     */
    private function validateRule($value, string $rule): void
    {
        Validators::assert($value, $rule);
    }
}
