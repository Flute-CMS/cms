<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Symfony\Component\HttpFoundation\Response;

final class CspNonce
{
    public const HEADER = 'X-Flute-Nonce';

    public const REPORT_PATH = '/csp-report';

    private const ATTRIBUTE = '_csp_nonce';

    /** Markup rendered with no application around it (a unit test) still gets one. */
    private static ?string $detached = null;

    public static function get(): string
    {
        if (!function_exists('request')) {
            return self::$detached ??= base64_encode(random_bytes(16));
        }

        $attributes = request()->attributes;
        $nonce = $attributes->get(self::ATTRIBUTE);

        if (!is_string($nonce)) {
            $nonce = self::echoed() ?? base64_encode(random_bytes(16));
            $attributes->set(self::ATTRIBUTE, $nonce);
        }

        return $nonce;
    }

    public static function used(): ?string
    {
        $nonce = function_exists('request') ? request()->attributes->get(self::ATTRIBUTE) : self::$detached;

        return is_string($nonce) ? $nonce : null;
    }

    /**
     * The page's own nonce, sent back by its htmx requests: a fragment is swapped into that page and runs
     * under its policy. Never a page the shared cache keeps: htmx answers are not stored (PageCacheStore).
     */
    public static function echoed(): ?string
    {
        if (!function_exists('request')) {
            return null;
        }

        $request = request();
        $value = (string) $request->headers->get(self::HEADER, '');

        return $request->headers->get('HX-Request') === 'true' && preg_match('#^[A-Za-z0-9+/]{22}==$#', $value) === 1
            ? $value
            : null;
    }

    public static function attribute(): string
    {
        return ' nonce="' . self::get() . '"';
    }

    /** Markup from outside the views (the owner's code, analytics snippets): each of its scripts runs under this page's nonce. */
    public static function sign(string $html): string
    {
        return (string) preg_replace('/<script\b(?![^>]*\bnonce\s*=)/i', '<script' . self::attribute(), $html);
    }

    /** Markup kept from an earlier response: its scripts carried that response's nonce, they get this one's. */
    public static function carry(string $html, ?string $from): string
    {
        return $from === null ? $html : str_replace(' nonce="' . $from . '"', self::attribute(), $html);
    }

    public static function enforced(): bool
    {
        return function_exists('config') && (bool) config('app.csp_enforce', false);
    }

    /** `wasm-unsafe-eval` lets a page compile WebAssembly; it still runs no JavaScript from a string. */
    public static function scriptSrc(): string
    {
        return (
            "script-src 'nonce-"
            . self::get()
            . "' 'strict-dynamic' 'wasm-unsafe-eval'; report-uri "
            . self::REPORT_PATH
            . ';'
        );
    }

    public static function reportOnly(): string
    {
        return str_replace('; report-uri', "; object-src 'none'; base-uri 'self'; report-uri", self::scriptSrc());
    }

    /**
     * A 304 makes the browser keep its stored body, and its stored headers updated by these: a fresh nonce
     * there would no longer match the scripts of that body.
     */
    public static function keepStoredPolicy(Response $response): void
    {
        $response->headers->remove('Content-Security-Policy');
        $response->headers->remove('Content-Security-Policy-Report-Only');
    }
}
