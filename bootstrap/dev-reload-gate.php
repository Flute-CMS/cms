<?php

declare(strict_types = 1);

/**
 * Answered before the framework boots: a full container boot per poll costs ~1.5 s on a cold dev box.
 *
 * `?recompile=1` falls through to DevReloadController (needs the framework); any precondition miss returns false.
 */
if (!function_exists('flute_dev_reload_gate')) {
    function flute_dev_reload_gate(string $basePath): bool
    {
        $basePath = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR;

        $uriPath = (string) ( parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '' );
        if (!str_ends_with($uriPath, '/_dev/reload-stamp')) {
            return false;
        }

        if (( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'GET') {
            return false;
        }

        if (( $_GET['recompile'] ?? '' ) === '1') {
            return false;
        }

        // config/*.php hold literal values (no env()), so a bare include is safe and cheap.
        // Dev overlay (config-dev/) never DISABLES dev mode, so the base file is authoritative
        // for the "is this a dev install" gate.
        $config = @include $basePath . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        if (!is_array($config) || filter_var($config['development_mode'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
            return false;
        }

        if (!is_file($basePath . 'vendor/autoload.php')) {
            return false;
        }
        require_once $basePath . 'app/Helpers/Env.php';
        require_once $basePath . 'vendor/autoload.php';

        if (!class_exists(\Flute\Core\Support\DevReloadStampScanner::class)) {
            return false;
        }

        // Behind a proxy the visitor is known only to the framework, which reads the trusted forwarding headers.
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) || isset($_SERVER['HTTP_FORWARDED'])) {
            return false;
        }

        $debugIps = is_array($config['debug_ips'] ?? null) ? $config['debug_ips'] : [];
        if (!\Flute\Core\Support\DevReloadStampScanner::clientAllowed(
            (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ),
            $debugIps,
        )) {
            return false;
        }

        $lp = \Flute\Core\Support\DevReloadStampScanner::longPollSupported();
        [$style, $markup, $script, $styleFile, $markupFile, $scriptFile] =
            \Flute\Core\Support\DevReloadStampScanner::scan();

        // Long-poll: hold until a stamp grows past the client's known values or the window
        // elapses. Detection latency = one 200 ms tick instead of a client poll interval.
        if ($lp && ( $_GET['wait'] ?? '' ) === '1') {
            $knownStyle = (int) ( $_GET['style'] ?? 0 );
            $knownMarkup = (int) ( $_GET['markup'] ?? 0 );
            $knownScript = (int) ( $_GET['script'] ?? 0 );

            @set_time_limit(30);
            $deadline = microtime(true) + 8.0;

            while (
                $style <= $knownStyle
                && $markup <= $knownMarkup
                && $script <= $knownScript
                && microtime(true) < $deadline
            ) {
                usleep(200_000);
                [$style, $markup, $script, $styleFile, $markupFile, $scriptFile] =
                    \Flute\Core\Support\DevReloadStampScanner::scan();
            }
        }

        http_response_code(200);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        echo
            json_encode([
                'style' => $style,
                'markup' => $markup,
                'script' => $script,
                'styleFile' => $styleFile,
                'markupFile' => $markupFile,
                'scriptFile' => $scriptFile,
                'styleEditor' => \Flute\Core\Support\DevReloadStampScanner::editorUri($styleFile),
                'markupEditor' => \Flute\Core\Support\DevReloadStampScanner::editorUri($markupFile),
                'scriptEditor' => \Flute\Core\Support\DevReloadStampScanner::editorUri($scriptFile),
                // The gate never compiles SCSS — on a style change the client follows up with
                // `?recompile=1`, which routes through the framework (DevReloadController).
                'scssError' => null,
                'cssReady' => false,
                'lp' => $lp,
            ])
        ;

        return true;
    }
}
