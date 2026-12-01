<?php

declare(strict_types = 1);

require_once __DIR__ . '/service-page.php';
require_once __DIR__ . '/vendor-installer.php';

if (!function_exists('flute_vendor_gate')) {
    /**
     * Progress page that drives public/vendor-install.php; reloads itself once vendor/ is in place.
     * @return bool true when the request was handled and the caller must stop
     */
    function flute_vendor_gate(string $basePath): bool
    {
        $basePath = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR;

        if (flute_vendor_installed($basePath)) {
            return false;
        }

        $problems = flute_vendor_requirements($basePath);
        $state = flute_vendor_state($basePath);

        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Retry-After: 15');

        echo flute_vendor_gate_html($problems, is_string($state['error']) ? $state['error'] : null);

        return true;
    }

    /**
     * @param string[] $problems
     */
    function flute_vendor_gate_html(array $problems, ?string $lastError): string
    {
        $repo = flute_vendor_repo();
        $releases = 'https://github.com/' . $repo['owner'] . '/' . $repo['name'] . '/releases';

        $blockers = '';
        foreach ($problems as $problem) {
            $blockers .= '<li>' . htmlspecialchars($problem, ENT_QUOTES, 'UTF-8') . '</li>';
        }

        $canInstall = $problems === [] ? 'true' : 'false';
        $initialError = json_encode(
            $lastError ?? '',
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE,
        ) ?: '""';

        $t = 'flute_service_text';
        $manual = flute_service_manual_steps($t('vendor_manual_h'), $releases);
        $texts = json_encode(
            [
                'stoppedTitle' => $t('vendor_stopped_h1'),
                'stoppedLead' => $t('vendor_stopped_lead'),
                'failed' => $t('vendor_failed'),
                'ready' => $t('vendor_ready'),
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE,
        ) ?: '{}';

        $blockerBlock = $problems === []
            ? ''
            : '<div class="panel"><h2>' . $t('vendor_blocked_h') . '</h2><ul class="list">' . $blockers . '</ul></div>';

        return flute_service_page($t('vendor_h1'), <<<HTML
            <h1 id="title">{$t('vendor_h1')}</h1>
            <p class="lead" id="lead">{$t('vendor_lead')}</p>
            <div id="progress">
                <div class="bar bar--wait" id="track"><i id="bar"></i></div>
                <div class="status"><span id="label">{$t('vendor_starting')}</span><span id="timer">00:00</span></div>
            </div>
            <div class="notice" id="error" hidden></div>
            {$blockerBlock}
            <div class="panel" id="manual" hidden>{$manual}</div>
            <div class="actions"><button class="btn" id="retry" type="button" hidden>{$t('retry')}</button></div>
                <script>
                (function () {
                    var canInstall = {$canInstall};
                    var initialError = {$initialError};
                    var texts = {$texts};
                    var start = Date.now();
                    var label = document.getElementById('label');
                    var timer = document.getElementById('timer');
                    var track = document.getElementById('track');
                    var bar = document.getElementById('bar');
                    var errorBox = document.getElementById('error');
                    var manual = document.getElementById('manual');
                    var retry = document.getElementById('retry');
                    var polling = null;

                    function pad(n) { return n < 10 ? '0' + n : n; }
                    setInterval(function () {
                        var s = Math.floor((Date.now() - start) / 1000);
                        timer.textContent = pad(Math.floor(s / 60)) + ':' + pad(s % 60);
                    }, 1000);

                    function showError(message) {
                        errorBox.hidden = !message;
                        errorBox.textContent = message;
                        manual.hidden = false;
                        retry.hidden = false;
                        document.getElementById('progress').hidden = true;
                        document.getElementById('title').textContent = texts.stoppedTitle;
                        document.getElementById('lead').textContent = texts.stoppedLead;
                    }

                    function apply(data) {
                        if (typeof data.percent === 'number' && data.percent > 0) {
                            track.classList.remove('bar--wait');
                            bar.style.width = Math.min(100, data.percent) + '%';
                        }

                        if (data.message) label.textContent = data.message;

                        if (data.phase === 'error') {
                            clearInterval(polling);
                            showError(data.error || texts.failed);
                            return;
                        }

                        if (data.done) {
                            clearInterval(polling);
                            bar.style.width = '100%';
                            label.textContent = texts.ready;
                            setTimeout(function () { location.reload(); }, 600);
                        }
                    }

                    function tick() {
                        var x = new XMLHttpRequest();
                        x.open('POST', '/vendor-install.php', true);
                        x.timeout = 60000;
                        x.setRequestHeader('Accept', 'application/json');
                        x.onload = function () {
                            try { apply(JSON.parse(x.responseText)); } catch (e) {}
                        };
                        x.onerror = x.ontimeout = function () {};
                        x.send();
                    }

                    retry.addEventListener('click', function () {
                        var x = new XMLHttpRequest();
                        x.open('POST', '/vendor-install.php?reset=1', true);
                        x.onload = x.onerror = function () { location.reload(); };
                        x.send();
                    });

                    if (!canInstall) {
                        showError('');
                        return;
                    }

                    if (initialError) {
                        showError(initialError);
                        return;
                    }

                    polling = setInterval(tick, 1500);
                    setTimeout(tick, 300);
                })();
                </script>
            HTML, true);
    }
}
