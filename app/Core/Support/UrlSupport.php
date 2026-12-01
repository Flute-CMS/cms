<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Storage\PublicFiles;
use Nette\Utils\Validators;

class UrlSupport implements \JsonSerializable
{
    protected array $getParams;

    protected string $baseUrl;

    protected ?string $originalPath;

    /**
     * Construct a new UrlSupport instance.
     *
     * @param string|null $path   The base path of the URL.
     * @param array       $params The parameters to include in the URL.
     */
    public function __construct(?string $path = null, array $params = [])
    {
        $this->getParams = $params;

        $this->originalPath = $path;

        if (!empty($path) && Validators::isUrl($path)) {
            $this->baseUrl = $path;
        } elseif (!empty($path) && ( $remote = PublicFiles::address($path) ) !== null) {
            $this->baseUrl = $remote;
        } elseif (!empty($path) && $path[0] === '/') {
            $this->baseUrl = config('app.url') . $path;
        } elseif (!empty($path)) {
            $this->baseUrl = sprintf('%s/%s', config('app.url'), $path);
        } else {
            $this->baseUrl = request()->getBaseUrl();
        }
    }

    private const HREF = '~^(?:https?://|mailto:|tel:|steam://|//|#.)~i';

    private const DOMAIN = '~^[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:/|$)~i';

    /** A link an admin may save: a path, `#anchor`, `?query`, bare domain or an http(s)/mailto/tel/steam address — never script. */
    public static function isLink(string $url): bool
    {
        $bare = self::bare($url);

        return (
            mb_strlen($url) <= 255
            && ( preg_match('~^[/#?]~', $bare) === 1 || self::isHref($url) || preg_match(self::DOMAIN, $bare) === 1 )
        );
    }

    /** A link printed as typed: http(s), mailto:, tel:, steam://, `//host` or `#anchor`; anything else goes through url(). */
    public static function isHref(string $url): bool
    {
        return preg_match(self::HREF, self::bare($url)) === 1;
    }

    /** A saved link that leaves the site: as typed when isHref(), `https://` before a bare domain; null for a path on this site. */
    public static function external(string $url): ?string
    {
        $url = trim($url);

        if (self::isHref($url)) {
            return $url;
        }

        return preg_match(self::DOMAIN, $url) === 1 ? 'https://' . $url : null;
    }

    /** Browsers drop tabs, newlines and leading controls before reading the scheme, so `java\tscript:` is script. */
    private static function bare(string $url): string
    {
        return preg_replace('~[\x00-\x20\x7f]+~', '', $url) ?? '';
    }

    public function force(): string
    {
        return $this->baseUrl;
    }

    public function withGet(): self
    {
        $this->getParams = array_merge($_GET, $this->getParams);

        return $this;
    }

    public function addParams(array $params): self
    {
        $this->getParams = array_merge($this->getParams, $params);

        return $this;
    }

    public function removeParams(array $keys): self
    {
        foreach ($keys as $key) {
            unset($this->getParams[$key]);
        }

        return $this;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function setBaseUrl(string $baseUrl): self
    {
        $this->baseUrl = $baseUrl;

        return $this;
    }

    public function getParams(): array
    {
        return $this->getParams;
    }

    public function setParams(array $params): self
    {
        $this->getParams = $params;

        return $this;
    }

    public function getOriginalPath(): ?string
    {
        return $this->originalPath;
    }

    public function current(bool $withGet = false): string
    {
        return $withGet ? request()->getUri() : $this->currentWithoutGet();
    }

    public function currentWithoutGet(): string
    {
        return explode('?', request()->getUri(), 2)[0];
    }

    public function previous(): ?string
    {
        return request()->headers->get('referer');
    }

    public function get(): string
    {
        if (!$this->getParams) {
            return $this->baseUrl;
        }

        $separator = str_contains($this->baseUrl, '?') ? '&' : '?';
        if (str_ends_with($this->baseUrl, '?') || str_ends_with($this->baseUrl, '&')) {
            $separator = '';
        }

        return $this->baseUrl . $separator . http_build_query($this->getParams);
    }

    /**
     * @return string The URL as a string, including parameters if they exist.
     */
    public function __toString()
    {
        return $this->get();
    }

    /** A URL put into JSON (an event payload, an API answer) is its text, not `{}`. */
    public function jsonSerialize(): string
    {
        return $this->get();
    }
}
