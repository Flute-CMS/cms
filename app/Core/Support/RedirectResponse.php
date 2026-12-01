<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\SessionService;
use Nette\Utils\Strings;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse as BaseRedirectResponse;

class RedirectResponse extends BaseRedirectResponse
{
    protected FluteRequest $request;

    protected SessionService $session;

    protected RouterInterface $router;

    public function __construct(
        FluteRequest $request,
        SessionService $session,
        RouterInterface $routeDispatcher,
        ?string $to = null,
        int $status = 302,
        array $headers = [],
    ) {
        if ($to === null) {
            $to = $request->getUri();
        }

        parent::__construct($to, $status, $headers);

        $this->request = $request;
        $this->session = $session;
        $this->router = $routeDispatcher;

        if ($request->htmx()->isHtmxRequest()) {
            $this->headers->set('HX-Redirect', $to);
        }
    }

    /**
     * @param  string|array  $key
     * @param  mixed  $value
     * @return $this
     */
    public function with($key, $value = null): RedirectResponse
    {
        $key = is_array($key) ? $key : [$key => $value];

        foreach ($key as $k => $v) {
            $this->session->getFlashBag()->add($k, $v);
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function withCookies(array $cookies): RedirectResponse
    {
        foreach ($cookies as $cookie) {
            $this->headers->setCookie($cookie);
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function withInput(?array $input = null): RedirectResponse
    {
        $inputs = !is_null($input) ? $input : $this->request->input();
        $inputs = $this->removeFilesFromInput($inputs);

        foreach ($inputs as $key => $value) {
            $this->session->set("__input_{$key}", $value);
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function onlyInput(): RedirectResponse
    {
        return $this->withInput($this->request->only(func_get_args()));
    }

    /**
     * @return $this
     */
    public function exceptInput(): RedirectResponse
    {
        return $this->withInput($this->request->except(func_get_args()));
    }

    /**
     * @param  array|string  $values
     *
     * @return $this
     */
    public function withErrors($values): RedirectResponse
    {
        $errors = $this->session->get('error', []);

        if (!is_array($errors)) {
            $errors = [];
        }

        $errors = array_merge($errors, !is_array($values) ? [$values] : $values);

        $this->session->getFlashBag()->set('error', $errors);

        return $this;
    }

    /**
     * @return $this
     */
    public function withFragment(string $fragment): RedirectResponse
    {
        return $this->withoutFragment()->setTargetUrl($this->getTargetUrl() . '#' . Strings::after($fragment, '#'));
    }

    /**
     * @return $this
     */
    public function withoutFragment(): RedirectResponse
    {
        return $this->setTargetUrl(Strings::before($this->getTargetUrl(), '#'));
    }

    /**
     * @return $this
     */
    public function back(int $status = 302, array $headers = []): RedirectResponse
    {
        $targetUrl = $this->sanitizeBackUrl($this->request->headers->get('referer'));

        $this->setTargetUrl($targetUrl)->setStatusCode($status)->headers->add($headers);

        return $this;
    }

    public function getRequest(): ?FluteRequest
    {
        return $this->request;
    }

    public function setRequest(FluteRequest $request): void
    {
        $this->request = $request;
    }

    public function getSession(): ?SessionService
    {
        return $this->session;
    }

    public function setSession(SessionService $session): void
    {
        $this->session = $session;
    }

    /**
     * @return $this
     */
    public function route(
        string $name,
        array $parameters = [],
        int $status = 302,
        array $headers = [],
    ): RedirectResponse {
        $url = router()->url($name, $parameters);

        $this->setTargetUrl($url)->setStatusCode($status)->headers->add($headers);

        return $this;
    }

    /** A referer on another host or port falls back, so back() is never an open redirect. */
    protected function sanitizeBackUrl(?string $referer): string
    {
        $fallback = $this->backFallbackUrl();

        if (!$referer) {
            return $fallback;
        }

        $referer = trim($referer);
        if ($referer === '') {
            return $fallback;
        }

        if (str_starts_with($referer, '/')) {
            return LocalReturn::sanitize($referer, $this->request->getHost()) ?? $fallback;
        }

        $parsed = parse_url($referer);

        if (!$parsed || empty($parsed['host'])) {
            return $fallback;
        }

        $currentUrl = $this->request->getSchemeAndHttpHost();
        $currentScheme = parse_url($currentUrl, PHP_URL_SCHEME) ?: 'http';
        $currentHost = parse_url($currentUrl, PHP_URL_HOST);
        $currentPort = $this->normalizeUrlPort($currentScheme, parse_url($currentUrl, PHP_URL_PORT));
        $refererScheme = $parsed['scheme'] ?? $currentScheme;
        $refererPort = $this->normalizeUrlPort($refererScheme, $parsed['port'] ?? null);

        $hostMatches = $currentHost && strcasecmp($parsed['host'], $currentHost) === 0;
        $portMatches = $refererPort === $currentPort;

        return $hostMatches && $portMatches ? $referer : $fallback;
    }

    protected function backFallbackUrl(): string
    {
        return function_exists('config') ? ( config('app.url') ?: '/' ) : '/';
    }

    private function normalizeUrlPort(string $scheme, mixed $port): int
    {
        if ($port !== null) {
            return (int) $port;
        }

        return strtolower($scheme) === 'https' ? 443 : 80;
    }

    protected function removeFilesFromInput(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->removeFilesFromInput($value);
            }

            if ($value instanceof SymfonyUploadedFile) {
                unset($input[$key]);
            }
        }

        return $input;
    }
}
