<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use DateTimeImmutable;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Cookie;

class CookieService
{
    protected FluteRequest $request;

    protected array $cookies = [];

    /** @var array<string, string|null> written this request; null = removed */
    protected array $localCookies = [];

    /**
     * @param FluteRequest $request Current HTTP request.
     */
    public function __construct(FluteRequest $request)
    {
        $this->request = $request;
    }

    public function get(string $name, mixed $default = null): mixed
    {
        if (array_key_exists($name, $this->localCookies)) {
            return $this->localCookies[$name] ?? $default;
        }

        return $this->request->cookies->has($name) ? $this->request->cookies->get($name) : $default;
    }

    public function set(
        string $name,
        string $value,
        mixed $expire = null,
        string $path = '/',
        ?string $domain = null,
        bool $httpOnly = true,
        string $sameSite = 'Strict',
        ?bool $secure = null,
    ): void {
        $sameSite = $this->normalizeSameSite($sameSite);
        $secure ??= $this->request->isSecure();

        if ($sameSite === 'none') {
            $secure = true;
        }

        $cookie = new Cookie(
            name: $name,
            value: $value,
            expire: $this->getDateTime($expire),
            path: $path,
            domain: $domain,
            secure: $secure,
            httpOnly: $httpOnly,
            raw: false,
            sameSite: $sameSite,
        );
        $this->cookies[$name] = $cookie;
        $this->localCookies[$name] = $value;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->localCookies)
            ? $this->localCookies[$name] !== null
            : $this->request->cookies->has($name);
    }

    public function remove(string $name, string $path = '/', ?string $domain = null): void
    {
        $this->set($name, '', ElapsedTime::shift(new DateTimeImmutable(), -3600), $path, $domain);
        $this->localCookies[$name] = null;
    }

    /**
     * Adds all cookies set during the current request to the response headers.
     *
     * @param ResponseEvent $event Response event object.
     */
    public function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();

        foreach ($this->cookies as $cookie) {
            $response->headers->setCookie($cookie);
        }

        $event->setResponse($response);
    }

    protected function getDateTime(mixed $expire): DateTimeImmutable
    {
        if ($expire instanceof DateTimeImmutable) {
            return $expire;
        }

        if (is_numeric($expire)) {
            $seconds = (int) $expire;

            return ElapsedTime::shift(new DateTimeImmutable(), $seconds);
        }

        return ( new DateTimeImmutable() )->modify('+30 days');
    }

    /**
     * @return 'lax'|'strict'|'none'
     */
    private function normalizeSameSite(string $sameSite): string
    {
        return match (strtolower($sameSite)) {
            'strict' => 'strict',
            'none' => 'none',
            default => 'lax',
        };
    }
}
