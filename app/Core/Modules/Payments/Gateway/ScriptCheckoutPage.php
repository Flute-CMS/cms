<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A bare page that loads a gateway's library; its policy lets only the library's host run, plus our inline script by nonce.
 */
final class ScriptCheckoutPage
{
    public static function response(Checkout $checkout, string $title, string $fallbackUrl): Response
    {
        if ($checkout->kind !== Checkout::SCRIPT || $checkout->url === null || $checkout->call === null) {
            throw new InvalidArgumentException('Not a script checkout');
        }

        $host = self::origin($checkout->url);
        $nonce = base64_encode(random_bytes(16));
        $data = (string) json_encode(
            ['call' => $checkout->call, 'argument' => $checkout->argument],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE,
        );
        $e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        $html =
            '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="referrer" content="no-referrer">'
            . '<title>'
            . $e($title)
            . '</title></head><body>'
            . '<p>'
            . $e($title)
            . '</p>'
            . '<p id="checkout-failed" hidden><a href="'
            . $e($fallbackUrl)
            . '">'
            . $e(__('lk.pay.unavailable'))
            . '</a></p>'
            . '<noscript><a href="'
            . $e($fallbackUrl)
            . '">'
            . $e(__('lk.pay.unavailable'))
            . '</a></noscript>'
            . '<script type="application/json" id="checkout-data">'
            . $data
            . '</script>'
            . '<script src="'
            . $e($checkout->url)
            . '" nonce="'
            . $nonce
            . '"></script>'
            . '<script nonce="'
            . $nonce
            . '">(function () {'
            . 'var d = JSON.parse(document.getElementById("checkout-data").textContent);'
            . 'var owner = null, fn = window;'
            . 'd.call.split(".").forEach(function (k) { owner = fn; fn = fn != null ? fn[k] : undefined; });'
            . 'if (typeof fn !== "function") { document.getElementById("checkout-failed").hidden = false; return; }'
            . 'fn.call(owner, d.argument);'
            . '})();</script>'
            . '</body></html>';

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => self::policy($host, $nonce),
        ]);
    }

    /**
     * The gateway's widget in our frame: it reports ready, paid (credits nothing; the parent waits for the invoice), closed or failed.
     */
    public static function widget(Checkout $checkout, string $title): Response
    {
        if ($checkout->kind !== Checkout::WIDGET || $checkout->url === null) {
            throw new InvalidArgumentException('Not a widget checkout');
        }

        $nonce = base64_encode(random_bytes(16));
        $data = (string) json_encode(
            ['src' => $checkout->url, 'data' => (object) $checkout->fields, 'config' => $checkout->argument],
            JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES,
        );
        // The glue is the driver's own file; a closing tag inside it must not end our script.
        $glue = str_ireplace('</script', '<\\/script', $checkout->glue);

        $html =
            self::head($title)
            . '<style>html,body{margin:0;min-height:100%;background:transparent}#flute-widget{min-height:100vh}</style>'
            . '</head><body><div id="flute-widget"></div>'
            . '<script type="application/json" id="checkout-data">'
            . $data
            . '</script>'
            . '<script nonce="'
            . $nonce
            . '">'
            . self::BRIDGE
            . '</script>'
            . '<script nonce="'
            . $nonce
            . '">'
            . $glue
            . "\n</script>"
            . '<script nonce="'
            . $nonce
            . '">'
            . self::LOADER
            . '</script>'
            . '</body></html>';

        $response = self::html($html, self::policy($checkout->origins, $nonce, "'self'"));
        // Only the gateway's own frames may ask for Apple / Google Pay (the frame tag still has to allow it).
        $response->headers->set('Permissions-Policy', 'payment=(self "' . implode('" "', $checkout->origins) . '")');

        return $response;
    }

    /** Our frame could not show a widget: the parent page opens the ordinary payment page. */
    public static function fallback(string $title): Response
    {
        $nonce = base64_encode(random_bytes(16));

        return self::html(
            self::head($title)
            . '</head><body><script nonce="'
            . $nonce
            . '">'
            . self::BRIDGE
            . 'FluteWidget.ui.failed();</script></body></html>',
            self::policy([], $nonce, "'self'"),
        );
    }

    /** @param string|list<string> $hosts */
    public static function policy(string|array $hosts, string $nonce, string $ancestors = "'none'"): string
    {
        $list = implode(' ', (array) $hosts);
        $with = static fn(string $head): string => trim($head . ' ' . $list);

        return implode('; ', [
            "default-src 'none'",
            $with("script-src 'nonce-{$nonce}'"),
            $list !== '' ? 'connect-src ' . $list : "connect-src 'none'",
            $list !== '' ? 'frame-src ' . $list : "frame-src 'none'",
            $with('img-src') . ' data:',
            $with("style-src 'unsafe-inline'"),
            $list !== '' ? 'font-src ' . $list : "font-src 'none'",
            $list !== '' ? 'form-action ' . $list : "form-action 'none'",
            "base-uri 'none'",
            "frame-ancestors {$ancestors}",
        ]);
    }

    /** `ui` for the driver's glue; every state goes to the parent page of our own origin only. */
    private const BRIDGE =
        'window.FluteWidget = (function () {'
            . 'var sent = {};'
            . 'function tell(state) { if (sent[state] && state !== "ready") return;'
            // Closing the gateway's window after it said "paid" leaves our window waiting for the invoice.
            . ' if (state === "closed" && sent.paid) return; sent[state] = true;'
            . ' if (window.parent !== window) window.parent.postMessage({ fluteWidget: state }, window.location.origin); }'
            . 'return { ui: { mount: document.getElementById("flute-widget"),'
            . ' ready: function () { tell("ready"); }, paid: function () { tell("paid"); },'
            . ' closed: function () { tell("closed"); }, failed: function () { tell("failed"); } } };'
            . '})();';

    /** Loads the gateway's library, then hands the driver's glue the config; any failure is `failed`. */
    private const LOADER =
        '(function () {'
            . 'var d = JSON.parse(document.getElementById("checkout-data").textContent), ui = FluteWidget.ui;'
            . 'if (typeof FluteWidget.start !== "function") { ui.failed(); return; }'
            . 'var s = document.createElement("script"), n = document.currentScript && document.currentScript.nonce;'
            . 's.src = d.src; s.async = true;'
            // A library that adds inline code of its own reads our nonce from here (`data-csp-nonce`).
            . 'if (n) { s.nonce = n; s.setAttribute("data-csp-nonce", n); }'
            . 'Object.keys(d.data).forEach(function (k) { s.setAttribute("data-" + k, d.data[k]); });'
            . 's.onerror = function () { ui.failed(); };'
            . 's.onload = function () { try { FluteWidget.start(d.config, ui); } catch (e) { ui.failed(); } };'
            . 'document.head.appendChild(s);'
            . '})();';

    private static function head(string $title): string
    {
        return (
            '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="referrer" content="no-referrer">'
            . '<title>'
            . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
            . '</title>'
        );
    }

    private static function html(string $html, string $policy): Response
    {
        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => $policy,
        ]);
    }

    public static function origin(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $port = parse_url($url, PHP_URL_PORT);

        // `*.` leads a subdomain wildcard a gateway documents for its frames (CSP host-source).
        if ($host === '' || preg_match('/^(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host) !== 1) {
            throw new InvalidArgumentException('Checkout script URL has no plain host');
        }

        return $scheme . '://' . $host . ( $port !== null ? ':' . $port : '' );
    }
}
