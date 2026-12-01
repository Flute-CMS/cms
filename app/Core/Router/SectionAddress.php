<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Flute\Core\Controllers\SitemapController;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Services\FooterService;
use Flute\Core\Services\NavbarService;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * The first segment of a section's address as a site setting: `#[Route('/{@example.slug:example}/cart')]`
 * answers at `/example/cart` until `example.slug` is set to something else.
 */
final class SectionAddress
{
    /** `{@config.key:default}` in a route URI. */
    public const PLACEHOLDER = '/\{@([a-z0-9_]+(?:\.[a-z0-9_]+)+):([a-z0-9][a-z0-9-]*)\}/';

    /** Route option holding the URI as it was written, placeholder included. */
    public const OPTION = 'section_uri';

    /** First segments the engine or the web server answers itself, whatever is registered right now. */
    public const RESERVED = [
        'admin',
        'api',
        'wire',
        'live',
        'staff',
        'oauth',
        'install',
        'assets',
        'storage',
        'uploads',
    ];

    /**
     * Settings that hold a link and follow the section it points into; {@see follows()} adds one.
     *
     * @var list<string>
     */
    private static array $links = ['auth.terms_url', 'auth.privacy_url', 'lk.oferta_url', 'legal.rules_url'];

    /** The setting under $key holds a site path (`/example/terms`): when the section it leads into moves, so does the value. */
    public static function follows(string $key): void
    {
        if (!in_array($key, self::$links, true)) {
            self::$links[] = $key;
        }
    }

    /** A lowercase path segment of letters, digits and hyphens, or null when the value cannot be an address. */
    public static function clean(mixed $value): ?string
    {
        $slug = is_string($value) ? strtolower(trim($value, " \t\n\r/")) : '';

        return preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/', $slug) === 1 ? $slug : null;
    }

    /**
     * A path written as in a route — `/{@example.slug:example}/cart` — at the address the section has now.
     * Needs no router: works while the module's routes are not registered (install, a disabled module).
     */
    public static function path(string $uri): string
    {
        return (string) preg_replace_callback(
            self::PLACEHOLDER,
            static fn(array $match): string => self::clean(config($match[1])) ?? $match[2],
            $uri,
        );
    }

    /** Where past addresses of the section are remembered: a list beside the key itself. */
    public static function formerKey(string $key): string
    {
        return $key . '_former';
    }

    /**
     * Why the section behind $key cannot move to $slug; null when it can.
     *
     * @return 'reserved'|'taken'|null
     */
    public static function refusal(string $key, string $slug): ?string
    {
        if (in_array($slug, self::RESERVED, true) || file_exists(path('public/' . $slug))) {
            return 'reserved';
        }

        foreach (router()->getRoutes() as $route) {
            $own = str_contains((string) $route->getOption(self::OPTION), '{@' . $key . ':');
            if (!$own && explode('/', ltrim($route->getPath(), '/'), 2)[0] === $slug) {
                return 'taken';
            }
        }

        // A redirect rule answers before the page does: the section would never open.
        return Redirect::findOne(['fromUrl' => '/' . $slug]) !== null ? 'taken' : null;
    }

    /**
     * The section moved: the old address is remembered, links in the menu, the footer, the redirect
     * rules and the link settings ({@see follows()}) follow, compiled routes and stored pages are dropped.
     */
    public static function moved(string $key, string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        // The new address is nobody's past address any more — neither after a return nor for another section.
        foreach (array_keys(router()->sectionAddresses() + [$key => $to]) as $known) {
            $former = self::former($known);
            $next = array_values(array_diff($former, [$to]));
            if ($known === $key) {
                $next = array_values(array_unique([...$next, $from]));
            }
            if ($next !== $former) {
                config()->set(self::formerKey($known), $next);
            }
        }
        foreach (self::$links as $link) {
            $url = config($link);
            $url = is_string($url) ? self::rebase($url, $from, $to) : null;
            if ($url !== null) {
                config()->set($link, $url);
            }
        }
        config()->save();
        router()->followSectionAddresses();

        foreach ([NavbarItem::class, FooterItem::class] as $entity) {
            foreach ($entity::query()
                ->where('url', 'like', '/' . $from . '%')
                ->fetchAll() as $item) {
                $url = self::rebase((string) $item->url, $from, $to);
                if ($url !== null) {
                    $item->url = $url;
                    $item->save();
                }
            }
        }

        // A rule that led into the section leads straight to the new address; one that would now lead to itself goes.
        foreach (Redirect::query()
            ->where('toUrl', 'like', '/' . $from . '%')
            ->fetchAll() as $rule) {
            $url = self::rebase($rule->toUrl, $from, $to);
            if ($url === null) {
                continue;
            }
            if ($url === $rule->fromUrl) {
                $rule->delete();

                continue;
            }
            $rule->toUrl = $url;
            $rule->save();
        }

        cache()->delete('flute.redirects.all');
        cache()->delete(SitemapController::CACHE_KEY);
        cache()->deleteByTag(NavbarService::CACHE_TAG);
        cache()->deleteByTag(FooterService::CACHE_TAG);
        PageCacheStore::flush();
        CompiledRouteDumper::forget();
    }

    /**
     * Nothing answered, and the first segment is a section's past address: 301 to the same place
     * under the present one, the rest of the path and the query kept. No database, one hop.
     *
     * @param array<string, string> $addresses config key => present first segment
     */
    public static function forward(FluteRequest $request, array $addresses): ?Response
    {
        if ($addresses === [] || !$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return null;
        }

        $path = $request->getPathInfo();
        $first = explode('/', ltrim($path, '/'), 2)[0];
        if ($first === '' || in_array($first, $addresses, true)) {
            return null;
        }

        foreach ($addresses as $key => $slug) {
            if (in_array($first, self::former($key), true)) {
                $query = (string) parse_url($request->getRequestUri(), PHP_URL_QUERY);

                return redirect(
                    '/' . $slug . substr($path, strlen($first) + 1) . ( $query === '' ? '' : '?' . $query ),
                    301,
                );
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function former(string $key): array
    {
        $former = config(self::formerKey($key), []);

        return is_array($former) ? array_values(array_filter($former, 'is_string')) : [];
    }

    /** $url under the new first segment, or null when it does not point into the section. */
    private static function rebase(string $url, string $from, string $to): ?string
    {
        $rest = substr($url, strlen($from) + 1);

        return str_starts_with($url, '/' . $from) && ( $rest === '' || str_contains('/?#', $rest[0]) )
            ? '/' . $to . $rest
            : null;
    }
}
