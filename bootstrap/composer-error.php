<?php

declare(strict_types=1);

require_once __DIR__ . '/service-page.php';

/** Error page shown when Composer dependencies are broken. */
function displayComposerError(Throwable $e, string $basePath): never
{
    http_response_code(500);
    header('Cache-Control: no-store');

    $errorMessage = $e->getMessage();
    $isCli = php_sapi_name() === 'cli';

    if ($isCli) {
        echo "\n";
        echo "╔══════════════════════════════════════════════════════════════╗\n";
        echo "║              FLUTE - COMPOSER ERROR                          ║\n";
        echo "╚══════════════════════════════════════════════════════════════╝\n\n";
        echo "Error: {$errorMessage}\n\n";
        echo "Dependencies are missing or corrupted.\n\n";
        echo "Option 1 - Via SSH:\n";
        echo "  1. cd {$basePath}\n";
        echo "  2. composer install\n";
        echo "  3. If fails: rm -rf vendor && composer install\n\n";
        echo "Option 2 - Manual (no SSH):\n";
        echo "  1. Go to: https://github.com/Flute-CMS/cms/releases\n";
        echo "  2. Download the archive with vendor for your version\n";
        echo "  3. Upload the vendor folder to the site root\n\n";
        exit(1);
    }

    $error = flute_service_breakable($errorMessage);
    $path = flute_service_breakable($basePath);

    $t = 'flute_service_text';

    $ssh = flute_service_steps($t('ssh_h'), [
        "<span>{$t('ssh_folder')} <code class='cmd'>cd {$path}</code></span>",
        "<span>{$t('ssh_install')} <code class='cmd'>composer install</code></span>",
        "<span>{$t('ssh_clean')} <code class='cmd'>rm -rf vendor &amp;&amp; composer install</code></span>",
    ]);
    $manual = flute_service_manual_steps($t('manual_h'), 'https://github.com/Flute-CMS/cms/releases');

    echo flute_service_page($t('deps_title'), <<<HTML
        <h1>{$t('deps_h1')}</h1>
        <p class="lead">{$t('deps_lead')}</p>
        <div class="panel">{$ssh}{$manual}</div>
        <details class="more">
            <summary>{$t('details')}</summary>
            <pre class="trace">{$error}</pre>
        </details>
        <div class="actions"><a class="btn" href="">{$t('check_again')}</a></div>
        <p class="hint">{$t('deps_hint')}</p>
        HTML, true);

    exit(1);
}

