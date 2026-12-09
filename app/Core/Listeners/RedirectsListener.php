<?php

declare(strict_types = 1);

namespace Flute\Core\Listeners;

use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Events\RoutingFinishedEvent;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\RedirectChain;

class RedirectsListener
{
    protected const CACHE_TIME = 3600;

    private const CACHE_KEY = 'flute.redirects.all';

    /** Drops the cached rule set; the ORM calls it on every write of a rule, its condition groups and conditions. */
    public static function forgetRules(): void
    {
        try {
            cache()->delete(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // A cache outage must not undo the rule's save; the rule set then expires within CACHE_TIME.
            logs()->warning($e);
        }
    }

    public static function onRoutingFinished(RoutingFinishedEvent $event): void
    {
        if (!is_installed()) {
            return;
        }

        $request = request();

        if ($request->isMethod('POST') || $request->isXmlHttpRequest()) {
            return;
        }

        foreach (self::candidates($request) as $redirect) {
            // Only a path or a web address: htmx follows HX-Redirect through location.href, so `javascript:` saved over the API would run.
            if (preg_match('~^(https?:)?/~i', (string) $redirect['toUrl']) !== 1) {
                continue;
            }

            if (self::checkConditions($redirect, $request)) {
                $event->setResponse(redirect($redirect['toUrl'], (int) ( $redirect['status'] ?? 302 )));

                return;
            }
        }
    }

    /**
     * Whether any rule is written for this request's path, with or without a query or conditions: a copy of the
     * page must not be stored there, or it would be served in place of the rule.
     */
    public static function hasRuleFor(FluteRequest $request): bool
    {
        $path = self::decoded($request->getPathInfo());

        foreach (array_keys(self::fetchRedirects()) as $from) {
            if (explode('?', (string) $from, 2)[0] === $path) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rules that answer this request, most specific first: a rule written with a
     * query string only matches the exact URI, a rule written as a bare path
     * also matches that path with any query attached.
     *
     * @return list<array<string, mixed>>
     */
    protected static function candidates(FluteRequest $request): array
    {
        $all = self::fetchRedirects();

        $uri = self::decoded($request->getRequestUri());
        $path = self::decoded($request->getPathInfo());

        if ($uri === $path) {
            return $all[$uri] ?? [];
        }

        return array_merge($all[$uri] ?? [], $all[$path] ?? []);
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    protected static function fetchRedirects(): array
    {
        return cache()->callback(
            self::CACHE_KEY,
            static function () {
                $redirects = Redirect::query()->load('conditionGroups')->load('conditionGroups.conditions')->fetchAll();

                if (empty($redirects)) {
                    return [];
                }

                $grouped = [];
                foreach ($redirects as $r) {
                    $grouped[self::decoded($r->fromUrl)][] = [
                        'id' => $r->id,
                        'toUrl' => $r->toUrl,
                        'status' => $r->statusCode === 301 ? 301 : 302,
                        'conditionGroups' => array_map(static fn($g) => [
                            'conditions' => array_map(static fn($c) => [
                                'type' => $c->type,
                                'operator' => $c->operator,
                                'value' => $c->value,
                            ], $g->conditions),
                        ], $r->conditionGroups),
                    ];
                }

                return self::withoutLoops($grouped);
            },
            self::CACHE_TIME,
        );
    }

    /**
     * A rule that leads back to its own address would lock the visitors out of it. Conditional rules stay: they may
     * stop matching on the way.
     *
     * @param array<string, list<array<string, mixed>>> $grouped
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function withoutLoops(array $grouped): array
    {
        $targets = [];

        foreach ($grouped as $from => $rules) {
            foreach ($rules as $rule) {
                if ($rule['conditionGroups'] === []) {
                    $targets[(string) $from] ??= $rule['toUrl'];
                }
            }
        }

        foreach ($grouped as $from => $rules) {
            $grouped[$from] = array_values(array_filter(
                $rules,
                static fn(array $rule): bool => (
                    $rule['conditionGroups'] !== []
                    || !RedirectChain::loops((string) $from, $rule['toUrl'], $targets)
                ),
            ));
        }

        return array_filter($grouped);
    }

    /**
     * Rules are typed as read (`/новости?tag=игры`), the request arrives percent-encoded. Each path segment and
     * each query key and value is decoded on its own, and a delimiter that was encoded stays encoded:
     * `/a%3Fb` and `?q=a%26b` never read as `/a?b` and `?q=a&b`.
     */
    public static function decoded(string $url): string
    {
        [$path, $query] = array_pad(explode('?', $url, 2), 2, null);

        $key = implode('/', array_map(
            static fn(string $segment): string => self::piece($segment, rawurldecode(...), '/?#'),
            explode('/', $path),
        ));

        if ($query === null || $query === '') {
            return $key;
        }

        $pairs = array_map(
            static function (string $pair): string {
                $parts = explode('=', $pair, 2);

                // Read as PHP reads a query string: `+` and `%20` are a space, `%2B` is a plus.
                return implode('=', array_map(static fn(string $part): string => self::piece(
                    $part,
                    urldecode(...),
                    '&=#',
                ), $parts));
            },
            explode('&', $query),
        );

        return $key . '?' . implode('&', $pairs);
    }

    /** @param callable(string): string $decode */
    private static function piece(string $raw, callable $decode, string $delimiters): string
    {
        $decoded = $decode($raw);

        if (!mb_check_encoding($decoded, 'UTF-8')) {
            return $raw;
        }

        $escape = ['%' => '%25'];
        foreach (str_split($delimiters) as $char) {
            $escape[$char] = rawurlencode($char);
        }

        return strtr($decoded, $escape);
    }

    private static function checkConditions(array $redirect, FluteRequest $request): bool
    {
        // A rule with no groups is unconditional and must always fire.
        if ($redirect['conditionGroups'] === []) {
            return true;
        }

        foreach ($redirect['conditionGroups'] as $group) {
            if (self::checkConditionGroup($group, $request)) {
                return true;
            }
        }

        return false;
    }

    private static function checkConditionGroup(array $group, FluteRequest $request): bool
    {
        if ($group['conditions'] === []) {
            return false;
        }

        foreach ($group['conditions'] as $condition) {
            if (!self::checkCondition($condition, $request)) {
                return false;
            }
        }

        return true;
    }

    private static function checkCondition(array $condition, FluteRequest $request): bool
    {
        if ((string) $condition['value'] === '') {
            return true;
        }

        $value = self::getRequestValue((string) $condition['type'], $request);

        if ($value === null || $value === '') {
            return false;
        }

        return match ($condition['operator']) {
            'equals' => $value === (string) $condition['value'],
            'not_equals' => $value !== (string) $condition['value'],
            'contains' => str_contains($value, (string) $condition['value']),
            'not_contains' => !str_contains($value, (string) $condition['value']),
            default => false,
        };
    }

    /**
     * Types that read a named slot of the request carry that name in the stored
     * type (`header:X-Forwarded-For`, `cookie:lang`, `query:utm_source`), which
     * leaves the condition value free to be the thing actually compared.
     */
    private static function getRequestValue(string $type, FluteRequest $request): ?string
    {
        [$kind, $name] = array_pad(explode(':', $type, 2), 2, null);

        $value = match ($kind) {
            'ip' => $request->getClientIp(),
            'referer' => $request->headers->get('referer'),
            'request_method' => $request->getMethod(),
            'user_agent' => $request->headers->get('user-agent'),
            'lang' => app()->getLang(),
            'header' => $name === null ? null : $request->headers->get($name),
            'cookie' => $name === null ? null : $request->cookies->get($name),
            'query' => $name === null ? null : $request->query->get($name),
            default => null,
        };

        return is_scalar($value) ? (string) $value : null;
    }
}
