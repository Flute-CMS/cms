<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

use Flute\Core\Enums\BootContext;
use Symfony\Component\HttpFoundation\Request;

final class EarlyHints
{
    /**
     * @return list<string>
     */
    public static function fromHtml(string $html): array
    {
        $end = stripos($html, '</head>');
        if ($end === false || preg_match_all('~<link\b[^>]*>~i', substr($html, 0, $end), $tags) === false) {
            return [];
        }

        $links = [];
        foreach ($tags[0] as $tag) {
            $attr = self::attributes($tag);
            $as = $attr['as'] ?? '';

            if (
                strtolower($attr['rel'] ?? '') !== 'preload'
                || ( $attr['href'] ?? '' ) === ''
                || !in_array($as, ['style', 'font', 'script', 'image'], true)
            ) {
                continue;
            }

            $href = (string) preg_replace_callback(
                '~[\x00-\x20<>"\x7f]~',
                static fn(array $c): string => rawurlencode($c[0]),
                $attr['href'],
            );
            $link = '<' . $href . '>; rel=preload; as=' . $as;
            if (isset($attr['type']) && preg_match('~^[\w.+/-]+$~', $attr['type']) === 1) {
                $link .= '; type="' . $attr['type'] . '"';
            }
            if (array_key_exists('crossorigin', $attr)) {
                $link .= '; crossorigin';
            }

            $links[] = $link;
        }

        return array_values(array_unique($links));
    }

    // The admin is left out: its bundles would become the hints of the next public page.
    public static function isNavigation(Request $request): bool
    {
        return (
            $request->isMethod('GET')
            && BootContext::fromPath($request->getPathInfo()) !== BootContext::Admin
            && !$request->headers->has('HX-Request')
            && !$request->headers->has('X-Flute-Prefetch')
            && ( $request->headers->get('Sec-Fetch-Mode') ?? 'navigate' ) === 'navigate'
            && str_contains((string) $request->headers->get('Accept', 'text/html'), 'text/html')
        );
    }

    /**
     * ponytail: one list for the whole site, taken from the last page rendered; a stylesheet only one page
     * uses is preloaded on others too (one wasted fetch). Key it by route when that shows up in a profile.
     */
    public static function send(Request $request, ServerEnvironment $env): bool
    {
        if (!self::isNavigation($request) || DeliveryPolicy::earlyHints($env) !== DeliveryPolicy::HINTS_SEND) {
            return false;
        }

        $hints = DeliveryState::hints();
        if ($hints === [] || headers_sent()) {
            return false;
        }

        foreach ($hints as $hint) {
            header('Link: ' . $hint, false);
        }

        headers_send(103);
        header_remove('Link');

        return true;
    }

    /** @return array<string, string> */
    private static function attributes(string $tag): array
    {
        preg_match_all(
            '~([a-z-]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?~i',
            substr($tag, 5),
            $m,
            PREG_SET_ORDER,
        );

        $out = [];
        foreach ($m as $match) {
            $value = ( $match[2] ?? '' ) . ( $match[3] ?? '' ) . ( $match[4] ?? '' );
            $out[strtolower($match[1])] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
        }

        return $out;
    }
}
