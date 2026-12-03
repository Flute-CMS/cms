<?php
declare(strict_types=1);

$currentPath = dirname(realpath(__FILE__) ?: __FILE__);
$publicPath  = $currentPath . DIRECTORY_SEPARATOR . 'public';
$isWindows   = PHP_OS_FAMILY === 'Windows';

// An engine update renames vendor/ and app/, which the checks below read: while its journal holds the site,
// public/index.php answers with the maintenance page through the runner the update staged.
$fluteJournal = @file_get_contents($currentPath . '/storage/app/update/journal.json');
$fluteJournal = is_string($fluteJournal) ? json_decode($fluteJournal, true) : null;
if (
    is_array($fluteJournal)
    && ($fluteJournal['format'] ?? null) === 1
    && in_array($fluteJournal['phase'] ?? null, array('switch', 'migrate', 'verify', 'finish', 'rollback', 'stuck'), true)
) {
    require $publicPath . DIRECTORY_SEPARATOR . 'index.php';
    exit;
}

// --- Universal bridge --------------------------------------------------------
// The one true "works on any server" fallback: when enabled (a marker file exists)
// this root index.php acts as a safe front controller. Whatever server executes it
// — php -S with index.php as router, Apache/IIS/nginx that route requests here — it
// streams real static files out of public/ and boots the app from public/index.php,
// while denying every sensitive project path. No document root change, no restart.

$bridgeMarker = $currentPath . DIRECTORY_SEPARATOR . '.flute-serve-root';
$publicIndex  = $publicPath . DIRECTORY_SEPARATOR . 'index.php';
$vendorAutoload = $currentPath . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
$canBridge    = is_file($publicIndex) && is_file($vendorAutoload);
$bridgeActive = is_file($bridgeMarker) && $canBridge;

// The page's own two POST actions stay with it; every other request, POST included, is the site's.
$isSetupAction = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && in_array($_POST['action'] ?? null, ['enable_bridge', 'apply_fixes'], true);

// Once installed the page would show paths and the PHP version to anyone, so the bridge keeps every request.
$siteInstalled = false;
foreach (['config', 'config-dev'] as $cfgDir) {
    $installerCfg = $currentPath . DIRECTORY_SEPARATOR . $cfgDir . DIRECTORY_SEPARATOR . 'installer.php';
    $installerCfg = is_file($installerCfg) ? @include $installerCfg : null;
    if (is_array($installerCfg) && array_key_exists('finished', $installerCfg)) {
        $siteInstalled = filter_var($installerCfg['finished'], FILTER_VALIDATE_BOOLEAN);
    }
}

if ($bridgeActive && ($siteInstalled || (! $isSetupAction && ! isset($_GET['flute_setup'])))) {

    $reqPath = urldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
    $rel = ltrim(str_replace('\\', '/', $reqPath), '/');

    // Defence in depth: never expose project internals, even in router mode.
    $blocked = $rel !== '' && preg_match(
        '#^(\.env|\.git|\.flute-serve-root|vendor|packages|storage|config|config-dev|app|bootstrap|routes|resources|database|migrations|tests|node_modules|docker|setup|composer\.(json|lock)|package(-lock)?\.json|index\.php|router\.php)(/|$)#i',
        $rel
    );
    if ($blocked) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('403 Forbidden');
    }

    // Stream a real static asset that lives under public/ (css/js/images/fonts…).
    if ($rel !== '' && strtolower((string) pathinfo($rel, PATHINFO_EXTENSION)) !== 'php') {
        $publicReal = realpath($publicPath);
        $target = realpath($publicPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
        if ($publicReal !== false && $target !== false
            && is_file($target)
            && str_starts_with($target, $publicReal . DIRECTORY_SEPARATOR)) {
            static $mimes = [
                'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
                'json' => 'application/json', 'map' => 'application/json',
                'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
                'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
                'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
                'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
                'txt' => 'text/plain', 'xml' => 'application/xml', 'pdf' => 'application/pdf',
                'mp4' => 'video/mp4', 'webm' => 'video/webm', 'wasm' => 'application/wasm',
            ];
            $ext = strtolower((string) pathinfo($target, PATHINFO_EXTENSION));
            if (isset($mimes[$ext])) {
                header('Content-Type: ' . $mimes[$ext]);
            }
            header('Content-Length: ' . (string) filesize($target));
            readfile($target);
            exit;
        }
    }

    // Absolute URLs are built from config('app.url'), so when the site is opened on a
    // different host/port than configured (which is the whole point of a universal
    // fallback) assets/links point at the wrong origin. Rewrite the configured origin(s)
    // to the current request origin in the response — covers href/src, inline JS and
    // JSON-escaped (\/) forms alike.
    $scheme = ((! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
    $curOrigin = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

    $search = [];
    $replace = [];
    foreach (['config/app.php', 'config-dev/app.php'] as $cfgRel) {
        $cfgFile = $currentPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cfgRel);
        if (! is_file($cfgFile)) {
            continue;
        }
        $cfg = @include $cfgFile;
        $origin = is_array($cfg) && ! empty($cfg['url']) && is_string($cfg['url']) ? rtrim($cfg['url'], '/') : '';
        if ($origin === '' || $origin === $curOrigin || in_array($origin, $search, true)) {
            continue;
        }
        $search[] = $origin;
        $replace[] = $curOrigin;
        // JSON-escaped slashes (http:\/\/host) as emitted inside inline scripts
        $search[] = str_replace('/', '\\/', $origin);
        $replace[] = str_replace('/', '\\/', $curOrigin);
    }

    if ($search !== []) {
        ob_start(static fn (string $html): string => str_replace($search, $replace, $html));
    }

    // Boot the real application as if public/ were the document root.
    chdir($publicPath);
    $_SERVER['SCRIPT_FILENAME'] = $publicIndex;
    $_SERVER['SCRIPT_NAME']     = '/index.php';
    $_SERVER['PHP_SELF']        = '/index.php';
    $_SERVER['DOCUMENT_ROOT']   = $publicPath;
    require $publicIndex;
    exit;
}

// --- i18n (standalone; no CMS bootstrap) -------------------------------------

$setupLocales = ['en', 'ru', 'uk', 'de', 'es', 'fr', 'pl', 'pt', 'cs', 'ja', 'zh', 'bg', 'sv', 'uz', 'br'];

// ISO flags (emoji) — readable for all users without CDN
$setupLangFlags = [
    'en' => '🇺🇸', 'ru' => '🇷🇺', 'uk' => '🇺🇦', 'de' => '🇩🇪', 'es' => '🇪🇸',
    'fr' => '🇫🇷', 'pl' => '🇵🇱', 'pt' => '🇵🇹', 'br' => '🇧🇷', 'cs' => '🇨🇿',
    'ja' => '🇯🇵', 'zh' => '🇨🇳', 'bg' => '🇧🇬', 'sv' => '🇸🇪', 'uz' => '🇺🇿',
];

$parseAcceptLanguage = static function (string $header, array $supported): ?string {
    $scored = [];
    foreach (explode(',', $header) as $piece) {
        $piece = trim($piece);
        if ($piece === '') {
            continue;
        }
        $q = 1.0;
        if (preg_match('/;q=([0-9.]+)/i', $piece, $m)) {
            $q = (float) $m[1];
        }
        $tag = strtolower(trim(explode(';', $piece, 2)[0]));
        $primary = substr($tag, 0, 2);
        if ($primary === 'pt' && (str_contains($tag, 'br') || str_contains($tag, 'pt-br'))) {
            $primary = 'br';
        }
        if (! isset($scored[$primary]) || $q > $scored[$primary]) {
            $scored[$primary] = $q;
        }
    }
    arsort($scored, SORT_NUMERIC);
    foreach (array_keys($scored) as $code) {
        if (in_array($code, $supported, true)) {
            return $code;
        }
    }

    return null;
};

$detectSetupLang = static function (array $supported) use ($parseAcceptLanguage): string {
    // Explicit choice always wins
    foreach (['lang', 'l'] as $param) {
        if (isset($_GET[$param]) && is_string($_GET[$param])) {
            $code = preg_replace('/[^a-z]/', '', strtolower(substr($_GET[$param], 0, 8)));
            if (in_array($code, $supported, true)) {
                return $code;
            }
        }
    }
    if (isset($_COOKIE['flute_setup_lang']) && is_string($_COOKIE['flute_setup_lang'])) {
        $code = preg_replace('/[^a-z]/', '', strtolower(substr($_COOKIE['flute_setup_lang'], 0, 8)));
        if (in_array($code, $supported, true)) {
            return $code;
        }
    }
    if (! empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
        $fromHeader = $parseAcceptLanguage((string) $_SERVER['HTTP_ACCEPT_LANGUAGE'], $supported);
        if ($fromHeader !== null) {
            return $fromHeader;
        }
    }

    return 'en';
};

$loadSetupI18n = static function (string $lang) use ($currentPath): array {
    $base = $currentPath . DIRECTORY_SEPARATOR . 'i18n' . DIRECTORY_SEPARATOR;
    $enPath = $base . 'en' . DIRECTORY_SEPARATOR . 'setup_root.php';
    $en = is_file($enPath) ? (require $enPath) : [];
    if (! is_array($en)) {
        $en = [];
    }
    if ($lang === 'en') {
        return $en;
    }
    $locPath = $base . $lang . DIRECTORY_SEPARATOR . 'setup_root.php';
    if (! is_file($locPath)) {
        return $en;
    }
    $loc = require $locPath;

    return is_array($loc) ? array_replace_recursive($en, $loc) : $en;
};

$setupLang = $detectSetupLang($setupLocales);
$T = $loadSetupI18n($setupLang);

// Persist explicit language choice
if (isset($_GET['lang']) && is_string($_GET['lang'])) {
    $cookieLang = preg_replace('/[^a-z]/', '', strtolower(substr($_GET['lang'], 0, 8)));
    if (in_array($cookieLang, $setupLocales, true)) {
        // HTTP (local) must allow non-secure cookie
        setcookie('flute_setup_lang', $cookieLang, [
            'expires'  => time() + 365 * 24 * 3600,
            'path'     => '/',
            'secure'   => false,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['flute_setup_lang'] = $cookieLang;
        $setupLang = $cookieLang;
        $T = $loadSetupI18n($setupLang);
    }
}

/**
 * @param array<string, string|int|float> $replace
 */
$t = static function (string $key, array $replace = []) use (&$T): string {
    $parts = explode('.', $key);
    $v = $T;
    foreach ($parts as $p) {
        if (! is_array($v) || ! array_key_exists($p, $v)) {
            return $key;
        }
        $v = $v[$p];
    }
    if (! is_string($v)) {
        return $key;
    }
    foreach ($replace as $k => $val) {
        $v = str_replace(':' . $k, (string) $val, $v);
    }

    return $v;
};

/**
 * @return list<string>|array<string, mixed>|string|null
 */
$tRaw = static function (string $key) use (&$T) {
    $parts = explode('.', $key);
    $v = $T;
    foreach ($parts as $p) {
        if (! is_array($v) || ! array_key_exists($p, $v)) {
            return null;
        }
        $v = $v[$p];
    }

    return $v;
};

// --- File templates for safe project-local fixes -----------------------------

// Word for word the shipped .htaccess, for an upload that lost it.
$tplRootHtaccess = <<<'HTA'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>

# Without mod_rewrite the rule above does not run and this folder is served as it is. Dot files, the
# dependency manifests, .git, vendor/, packages/ and docker/ are refused here; app/, bootstrap/, config/,
# i18n/, storage/ and tests/ each carry their own .htaccess.
<FilesMatch "^(\.(?!well-known)|composer\.(json|lock)$)">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>
<IfModule mod_alias.c>
    RedirectMatch 403 ^/vendor(\.__replaced__[^/]*)?(/|$)
    RedirectMatch 403 /\.git(/|$)
    RedirectMatch 403 ^/(packages|docker)(/|$)
</IfModule>
HTA;

$tplRootWebConfig = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<configuration>
    <system.webServer>
        <rewrite>
            <rules>
                <rule name="FluteToPublic" stopProcessing="true">
                    <match url="^(.*)$" />
                    <conditions logicalGrouping="MatchAll">
                        <add input="{REQUEST_URI}" pattern="^/public/" negate="true" />
                    </conditions>
                    <action type="Rewrite" url="public/{R:1}" />
                </rule>
            </rules>
        </rewrite>
        <defaultDocument>
            <files>
                <clear />
                <add value="index.php" />
            </files>
        </defaultDocument>
    </system.webServer>
</configuration>
XML;

$tplPublicHtaccess = <<<'HTA'
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On
    ErrorDocument 503 /maintenance.html

    RewriteCond %{DOCUMENT_ROOT}/.maintenance-composer -f
    RewriteCond %{DOCUMENT_ROOT}/../vendor/autoload.php !-f
    RewriteCond %{REQUEST_URI} !^/maintenance\.html$
    RewriteCond %{REQUEST_URI} !^/maintenance-check\.php$
    RewriteCond %{REQUEST_URI} !^/assets/
    RewriteCond %{REQUEST_URI} !^/favicon\.ico$
    RewriteCond %{REQUEST_URI} !^/robots\.txt$
    RewriteCond %{REQUEST_URI} !^/sw\.js$
    RewriteRule ^ - [R=503,L]

    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
HTA;

$tplRouterPhp = <<<'PHP'
<?php
declare(strict_types=1);

/**
 * PHP built-in server router when document root is the project root.
 * Prefer: php -S 127.0.0.1:8080 -t public
 * Fallback: php -S 127.0.0.1:8080 router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$public = __DIR__ . DIRECTORY_SEPARATOR . 'public';
$file = $public . str_replace('/', DIRECTORY_SEPARATOR, $uri);

if ($uri !== '/' && is_file($file)) {
    return false;
}

require $public . DIRECTORY_SEPARATOR . 'index.php';
PHP;

$publicPathFwd = str_replace('\\', '/', $publicPath);

$tplNginxSnippet = <<<NGX
# Generated by Flute root setup helper — include or copy into your server block.
# Correct fix: set root to the public/ directory (recommended).

server {
    listen 80;
    server_name _;

    root {$publicPathFwd};
    index index.php;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \\.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php-fpm.sock; # or 127.0.0.1:9000
    }

    location ~ /\\.(?!well-known).* {
        deny all;
    }
}
NGX;

$tplCaddySnippet = <<<CDY
# Generated by Flute root setup helper.
# Point the site root at public/ (path below).

:80 {
    root * {$publicPathFwd}
    encode gzip
    php_fastcgi unix//run/php/php-fpm.sock
    file_server
    try_files {path} {path}/ /index.php?{query}
}
CDY;

$runtimeDirs = [
    'storage',
    'storage/logs',
    'storage/app',
    'storage/app/cache',
    'storage/app/temp',
    'storage/backup',
    'storage/framework',
    'storage/framework/sessions',
    'public/uploads',
    'public/assets/uploads',
];

/**
 * @return array{ok:bool, skipped?:bool, error?:string, detail?:string}
 */
$writeNewFile = static function (string $path, string $content, string $label) use ($isWindows, $t): array {
    if (file_exists($path)) {
        return ['ok' => false, 'skipped' => true, 'error' => $t('api.exists', ['label' => $label])];
    }

    $dir = dirname($path);
    if (! is_dir($dir)) {
        if (! @mkdir($dir, 0o755, true) && ! is_dir($dir)) {
            return ['ok' => false, 'error' => $t('api.no_dir', ['dir' => $dir])];
        }
    }

    if (! is_writable($dir)) {
        return ['ok' => false, 'error' => $t('api.not_writable', ['dir' => $dir])];
    }

    $written = @file_put_contents($path, $content);
    if ($written === false) {
        return ['ok' => false, 'error' => $t('api.write_failed', ['label' => $label])];
    }

    if (! $isWindows) {
        @chmod($path, 0o644);
    }

    return ['ok' => true, 'detail' => $t('api.created', ['label' => $label])];
};

/**
 * @param list<string> $dirs
 * @return array{ok:bool, error?:string, detail?:string}
 */
$ensureRuntimeDirs = static function (string $base, array $dirs, bool $windows) use ($t): array {
    $created = [];
    $fixed   = [];
    $failed  = [];

    foreach ($dirs as $rel) {
        $rel  = str_replace(['\\', '..'], ['/', ''], $rel);
        $rel  = trim($rel, '/');
        if ($rel === '' || str_contains($rel, '..')) {
            continue;
        }

        $path = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);

        if (! is_dir($path)) {
            if (@mkdir($path, 0o755, true) || is_dir($path)) {
                $created[] = $rel;
            } else {
                $failed[] = $rel . ' (mkdir)';
                continue;
            }
        }

        if (! is_writable($path)) {
            if (! $windows) {
                @chmod($path, 0o775);
            }
            if (is_writable($path)) {
                $fixed[] = $rel;
            } else {
                $failed[] = $rel . ' (writable)';
            }
        }
    }

    if ($failed !== []) {
        return [
            'ok'     => $created !== [] || $fixed !== [],
            'error'  => $t('api.runtime_partial', ['list' => implode(', ', $failed)]),
            'detail' => $t('api.runtime_detail', ['created' => (string) count($created), 'fixed' => (string) count($fixed)]),
        ];
    }

    if ($created === [] && $fixed === []) {
        return ['ok' => true, 'skipped' => true, 'detail' => $t('api.runtime_ok_skip')];
    }

    $parts = [];
    if ($created !== []) {
        $parts[] = $t('api.runtime_created', ['list' => implode(', ', $created)]);
    }
    if ($fixed !== []) {
        $parts[] = $t('api.runtime_perms', ['list' => implode(', ', $fixed)]);
    }

    return ['ok' => true, 'detail' => implode('; ', $parts)];
};

// --- Self-service handler (auto-fix via POST, returns JSON) -----------------

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'enable_bridge') {
    header('Content-Type: application/json; charset=utf-8');

    if (! $canBridge) {
        echo json_encode([
            'ok'      => false,
            'reload'  => false,
            'message' => $t('ui.bridge_no_app'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $markerWritten = @file_put_contents($bridgeMarker, "Flute serves the app from public/ through the root index.php bridge.\n");
    if ($markerWritten === false) {
        echo json_encode([
            'ok'      => false,
            'reload'  => false,
            'message' => $t('api.not_writable', ['dir' => $currentPath]),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Best effort: also give real servers a clean route into public/ (secure, no bridge hop).
    @$writeNewFile($currentPath . DIRECTORY_SEPARATOR . '.htaccess', $tplRootHtaccess . "\n", '.htaccess');
    @$writeNewFile($currentPath . DIRECTORY_SEPARATOR . 'web.config', $tplRootWebConfig . "\n", 'web.config');
    @$writeNewFile($publicPath . DIRECTORY_SEPARATOR . '.htaccess', $tplPublicHtaccess . "\n", 'public/.htaccess');
    @$ensureRuntimeDirs($currentPath, $runtimeDirs, $isWindows);

    echo json_encode([
        'ok'      => true,
        'reload'  => true,
        'message' => $t('ui.bridge_done'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'apply_fixes') {
    header('Content-Type: application/json; charset=utf-8');

    $raw = $_POST['fixes'] ?? [];
    if (is_string($raw)) {
        $raw = array_filter(array_map('trim', explode(',', $raw)));
    }
    if (! is_array($raw)) {
        $raw = [];
    }

    /** @var list<string> $requested */
    $requested = array_values(array_unique(array_filter(array_map(
        static fn ($v): string => is_string($v) ? $v : '',
        $raw
    ))));

    $allowed = [
        'root_htaccess',
        'root_webconfig',
        'public_htaccess',
        'runtime_dirs',
        'nginx_snippet',
        'caddy_snippet',
        'router_php',
    ];

    if ($requested === []) {
        echo json_encode([
            'ok'      => false,
            'results' => new \stdClass(),
            'message' => $t('api.no_fixes'),
            'reload'  => false,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $results = [];
    $anyOk   = false;

    foreach ($requested as $id) {
        if (! in_array($id, $allowed, true)) {
            $results[$id] = ['ok' => false, 'error' => $t('api.unknown_fix', ['id' => $id])];
            continue;
        }

        $result = match ($id) {
            'root_htaccess' => $writeNewFile(
                $currentPath . DIRECTORY_SEPARATOR . '.htaccess',
                $tplRootHtaccess . "\n",
                '.htaccess'
            ),
            'root_webconfig' => $writeNewFile(
                $currentPath . DIRECTORY_SEPARATOR . 'web.config',
                $tplRootWebConfig . "\n",
                'web.config'
            ),
            'public_htaccess' => $writeNewFile(
                $publicPath . DIRECTORY_SEPARATOR . '.htaccess',
                $tplPublicHtaccess . "\n",
                'public/.htaccess'
            ),
            'runtime_dirs' => $ensureRuntimeDirs($currentPath, $runtimeDirs, $isWindows),
            'nginx_snippet' => $writeNewFile(
                $currentPath . DIRECTORY_SEPARATOR . 'flute.nginx.conf.example',
                $tplNginxSnippet . "\n",
                'flute.nginx.conf.example'
            ),
            'caddy_snippet' => $writeNewFile(
                $currentPath . DIRECTORY_SEPARATOR . 'flute.Caddyfile.example',
                $tplCaddySnippet . "\n",
                'flute.Caddyfile.example'
            ),
            'router_php' => $writeNewFile(
                $currentPath . DIRECTORY_SEPARATOR . 'router.php',
                $tplRouterPhp . "\n",
                'router.php'
            ),
            default => ['ok' => false, 'error' => $t('api.not_implemented')],
        };

        if (! empty($result['ok']) && empty($result['skipped'])) {
            $anyOk = true;
        }

        $results[$id] = $result;
    }

    $messages = [];
    foreach ($results as $id => $r) {
        if (! empty($r['ok'])) {
            $messages[] = ($r['detail'] ?? $t('api.ok_suffix', ['id' => $id]))
                . (! empty($r['skipped']) ? $t('api.skip_suffix') : '');
        } elseif (! empty($r['skipped'])) {
            $messages[] = $r['error'] ?? $t('api.skip_id', ['id' => $id]);
        } else {
            $messages[] = $r['error'] ?? $t('api.err_id', ['id' => $id]);
        }
    }

    echo json_encode([
        'ok'      => $anyOk || array_reduce($results, static fn ($c, $r) => $c && (! empty($r['ok']) || ! empty($r['skipped'])), true),
        'results' => $results,
        'message' => implode(' · ', $messages),
        'reload'  => $anyOk,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// --- Environment detection ---------------------------------------------------

$software   = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
$softwareL  = strtolower($software);
$osFamily   = PHP_OS_FAMILY;
$phpVersion = PHP_VERSION;
$sapi       = PHP_SAPI;
$isCliServer = $sapi === 'cli-server';

$serverType = 'unknown';
$serverName = $software !== '' ? $software : 'Unknown';
if (str_contains($softwareL, 'apache')) {
    $serverType = 'apache';  $serverName = 'Apache';
} elseif (str_contains($softwareL, 'nginx')) {
    $serverType = 'nginx';   $serverName = 'Nginx';
} elseif (str_contains($softwareL, 'microsoft-iis')) {
    $serverType = 'iis';     $serverName = 'Microsoft IIS';
} elseif (str_contains($softwareL, 'litespeed') || str_contains($softwareL, 'openlitespeed')) {
    $serverType = 'litespeed';
    $serverName = str_contains($softwareL, 'openlitespeed') ? 'OpenLiteSpeed' : 'LiteSpeed';
} elseif (str_contains($softwareL, 'caddy')) {
    $serverType = 'caddy';   $serverName = 'Caddy';
} elseif ($isCliServer) {
    $serverType = 'php';
    $serverName = 'PHP built-in server';
}

$pathL = strtolower(str_replace('\\', '/', $currentPath));
$stackName = null;
if (str_contains($pathL, 'ospanel') || str_contains($pathL, 'openserver')) {
    $stackName = 'Open Server Panel';
} elseif (str_contains($pathL, 'laragon')) {
    $stackName = 'Laragon';
} elseif (str_contains($pathL, 'xampp')) {
    $stackName = 'XAMPP';
} elseif (str_contains($pathL, 'wamp')) {
    $stackName = 'WampServer';
} elseif (str_contains($pathL, 'mamp')) {
    $stackName = 'MAMP';
}

$isDocker = file_exists('/.dockerenv') || getenv('container') !== false;

// Shared stack requirements (same idea as Laravel deployment docs: public/ + PHP + extensions)
$reqPhpMin = '8.2';
$reqExtensionsFile = $currentPath . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'required-extensions.php';
$missingExtensions = array_values(array_filter(
    is_file($reqExtensionsFile) ? (array) require $reqExtensionsFile : [],
    static fn ($ext): bool => is_string($ext) && ! extension_loaded($ext)
));
$reqWritable = ['storage', 'storage/logs', 'storage/app/cache', 'public/uploads', 'public/assets/uploads'];

$panelIcons = [
    'fastpanel' => 'bolt', 'plesk' => 'plesk', 'cpanel' => 'cpanel', 'directadmin' => 'bolt',
    'ispmanager' => 'bolt', 'hestia' => 'bolt', 'vesta' => 'bolt', 'aapanel' => 'bolt',
    'cyberpanel' => 'bolt', 'cloudpanel' => 'bolt', 'ispconfig' => 'bolt', 'cwp' => 'bolt',
    'webmin' => 'bolt', 'runcloud' => 'bolt', 'serverpilot' => 'bolt', 'froxlor' => 'bolt',
    'brainycp' => 'bolt', 'generic' => 'bolt',
];

$panelDisplayNames = [
    'fastpanel' => 'FASTPANEL', 'plesk' => 'Plesk', 'cpanel' => 'cPanel', 'directadmin' => 'DirectAdmin',
    'ispmanager' => 'ISPmanager', 'hestia' => 'HestiaCP', 'vesta' => 'VestaCP',
    'aapanel' => 'aaPanel / BT Panel', 'cyberpanel' => 'CyberPanel', 'cloudpanel' => 'CloudPanel',
    'ispconfig' => 'ISPConfig', 'cwp' => 'CentOS Web Panel', 'webmin' => 'Webmin / Virtualmin',
    'runcloud' => 'RunCloud', 'serverpilot' => 'ServerPilot', 'froxlor' => 'Froxlor',
    'brainycp' => 'BrainyCP', 'generic' => $t('panel_common.generic_name'),
];

/**
 * Build localized panel UI from i18n keys.
 *
 * @return array{name:string,icon:string,hint:string,crumbs:list<string>,root_label:string,root_value:string,php_label:string,php_value:string,ext_label:string,notes:list<string>}
 */
$buildPanelUi = static function (string $key) use ($t, $tRaw, $publicPathFwd, $reqPhpMin, $panelIcons, $panelDisplayNames): array {
    $prefix = 'panels.' . $key . '.';
    $commonNotes = $tRaw('panel_common.default_notes');
    if (! is_array($commonNotes)) {
        $commonNotes = [];
    }
    $notes = $tRaw($prefix . 'notes');
    if (! is_array($notes)) {
        $notes = [];
    }
    $notes = array_map(
        static fn ($n): string => is_string($n) ? str_replace([':php', ':path'], [$reqPhpMin, $publicPathFwd], $n) : '',
        array_merge($commonNotes, $notes)
    );
    $crumbs = $tRaw($prefix . 'crumbs');
    if (! is_array($crumbs)) {
        $crumbs = $tRaw('panel_common.generic_crumbs');
    }
    if (! is_array($crumbs)) {
        $crumbs = [];
    }

    return [
        'name'       => $panelDisplayNames[$key] ?? $key,
        'icon'       => $panelIcons[$key] ?? 'bolt',
        'hint'       => $t($prefix . 'hint', ['path' => $publicPathFwd, 'php' => $reqPhpMin]),
        'crumbs'     => array_values(array_filter($crumbs, 'is_string')),
        'root_label' => $t($prefix . 'root_label'),
        'root_value' => $publicPathFwd,
        'php_label'  => $t($prefix . 'php_label'),
        'php_value'  => $t('panel_common.php_value', ['php' => $reqPhpMin]),
        'ext_label'  => $t($prefix . 'ext_label'),
        'notes'      => $notes,
    ];
};

// Hosting / server panels (first match wins)
$panelProbes = [
    'fastpanel' => static function () use ($pathL): bool {
        return is_dir('/usr/local/fastpanel2')
            || is_dir('/usr/local/fastpanel2-nginx')
            || is_file('/usr/local/fastpanel2/app/db/fastpanel2.db')
            || is_dir('/usr/local/fastpanel')
            || getenv('FASTPANEL') !== false
            || str_contains($pathL, '/fastpanel')
            || str_contains($pathL, 'fastuser');
    },
    'plesk' => static fn (): bool => is_dir('/usr/local/psa')
        || getenv('PLESK_VERSION') !== false
        || is_file('/etc/psa/.psa.shadow')
        || is_dir('/opt/psa'),
    'cpanel' => static fn (): bool => is_dir('/usr/local/cpanel')
        || is_file('/var/cpanel/cpanel.config')
        || is_dir('/usr/local/cpanel/whostmgr')
        || getenv('CPANEL') !== false,
    'directadmin' => static fn (): bool => is_dir('/usr/local/directadmin')
        || is_file('/usr/local/directadmin/conf/directadmin.conf'),
    'ispmanager' => static fn (): bool => is_dir('/usr/local/mgr5')
        || is_dir('/usr/local/ispmgr')
        || is_file('/usr/local/mgr5/etc/ispmgr.conf')
        || is_file('/usr/local/mgr5/bin/core'),
    'hestia' => static fn (): bool => is_dir('/usr/local/hestia')
        || is_file('/usr/local/hestia/conf/hestia.conf'),
    'vesta' => static fn (): bool => is_dir('/usr/local/vesta')
        || is_file('/usr/local/vesta/conf/vesta.conf'),
    'aapanel' => static fn (): bool => is_dir('/www/server/panel')
        || is_file('/www/server/panel/class/panelPlugin.py')
        || is_dir('/www/server/panel/BTPanel')
        || is_file('/etc/init.d/bt'),
    'cyberpanel' => static fn (): bool => is_dir('/usr/local/CyberCP')
        || is_dir('/usr/local/lscp')
        || is_file('/usr/local/CyberCP/plogical/CyberCPLogFileWriter.py'),
    'cloudpanel' => static fn (): bool => is_dir('/home/clp')
        || is_dir('/etc/cloudpanel')
        || is_file('/usr/bin/clpctl'),
    'ispconfig' => static fn (): bool => is_dir('/usr/local/ispconfig')
        || is_file('/usr/local/ispconfig/server/lib/config.inc.php'),
    'cwp' => static fn (): bool => is_dir('/usr/local/cwpsrv') || is_dir('/usr/local/cwp'),
    'webmin' => static fn (): bool => is_dir('/etc/webmin')
        || is_dir('/usr/share/webmin')
        || is_file('/etc/webmin/miniserv.conf')
        || is_dir('/etc/webmin/virtual-server'),
    'runcloud' => static fn (): bool => is_dir('/etc/runcloud-agent')
        || is_dir('/var/runcloud')
        || is_file('/etc/runcloud_agent/config.json'),
    'serverpilot' => static fn (): bool => is_dir('/etc/serverpilot') || is_dir('/srv/users'),
    'froxlor' => static fn (): bool => is_dir('/var/www/froxlor')
        || is_file('/etc/froxlor/froxlor.conf.php'),
    'brainycp' => static fn (): bool => is_dir('/usr/local/brainycp') || is_dir('/var/brainycp'),
    'fastpanel_path' => static function () use ($pathL): bool {
        return str_contains($pathL, '/var/www/')
            && (is_dir('/var/www/fastuser') || is_dir('/home/fastuser') || getenv('FASTPANEL_USER') !== false);
    },
];

$panelKey  = null;
$panelName = null;
$panelIcon = 'bolt';

$panelUi   = null;
foreach ($panelProbes as $key => $probe) {
    try {
        if ($probe()) {
            $panelKey = $key === 'fastpanel_path' ? 'fastpanel' : $key;
            $panelUi = $buildPanelUi($panelKey);
            $panelName = $panelUi['name'];
            $panelIcon = $panelUi['icon'];

            break;
        }
    } catch (\Throwable) {
        // open_basedir / disabled functions
    }
}

if ($panelUi === null) {
    $gNotes = $tRaw('panel_common.generic_notes');
    if (! is_array($gNotes)) {
        $gNotes = [];
    }
    $gCrumbs = $tRaw('panel_common.generic_crumbs');
    if (! is_array($gCrumbs)) {
        $gCrumbs = [];
    }
    $defaultNotes = $tRaw('panel_common.default_notes');
    if (! is_array($defaultNotes)) {
        $defaultNotes = [];
    }
    $panelUi = [
        'name'       => $t('panel_common.generic_name'),
        'icon'       => 'bolt',
        'hint'       => $t('panel_common.generic_hint', ['path' => $publicPathFwd]),
        'crumbs'     => array_values(array_filter($gCrumbs, 'is_string')),
        'root_label' => $t('panel_common.generic_root'),
        'root_value' => $publicPathFwd,
        'php_label'  => $t('panel_common.generic_php'),
        'php_value'  => $t('panel_common.php_value', ['php' => $reqPhpMin]),
        'ext_label'  => $t('panel_common.generic_ext'),
        'notes'      => array_merge(
            array_values(array_filter($defaultNotes, 'is_string')),
            array_values(array_filter($gNotes, 'is_string'))
        ),
    ];
}

$isPlesk  = $panelKey === 'plesk';
$isCpanel = $panelKey === 'cpanel';
$isHostingPanel = $panelKey !== null;

$isShared = ! $isWindows && ! $isDocker && ! $isHostingPanel
    && str_contains($pathL, '/home/') && ! is_writable('/etc');

$publicPathEsc = str_replace('\\', '\\\\', $publicPath);

$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

// --- Checks & auto-fix catalog ---------------------------------------------

$rootWritable   = is_writable($currentPath);
$publicWritable = is_dir($publicPath) && is_writable($publicPath);
$htaccessPath   = $currentPath . DIRECTORY_SEPARATOR . '.htaccess';
$webConfigPath  = $currentPath . DIRECTORY_SEPARATOR . 'web.config';
$publicHtPath   = $publicPath . DIRECTORY_SEPARATOR . '.htaccess';
$routerPath     = $currentPath . DIRECTORY_SEPARATOR . 'router.php';
$nginxExPath    = $currentPath . DIRECTORY_SEPARATOR . 'flute.nginx.conf.example';
$caddyExPath    = $currentPath . DIRECTORY_SEPARATOR . 'flute.Caddyfile.example';

$htaccessExists = file_exists($htaccessPath);
$htaccessBody   = $htaccessExists ? (string) @file_get_contents($htaccessPath) : '';
$htaccessRoutesPublic = $htaccessBody !== '' && (bool) preg_match('/public\//i', $htaccessBody);

$modRewrite = null;
if (function_exists('apache_get_modules')) {
    $mods = @apache_get_modules();
    if (is_array($mods)) {
        $modRewrite = in_array('mod_rewrite', $mods, true);
    }
}

$checks = [
    ['label' => 'public/index.php', 'ok' => file_exists($publicPath . DIRECTORY_SEPARATOR . 'index.php')],
    ['label' => 'vendor/autoload.php', 'ok' => file_exists($currentPath . DIRECTORY_SEPARATOR . 'vendor/autoload.php')],
    ['label' => $t('ui.check_root_w'), 'ok' => $rootWritable],
    ['label' => $t('ui.check_public_w'), 'ok' => $publicWritable],
];

if ($htaccessExists) {
    $checks[] = [
        'label' => $t('ui.check_htaccess'),
        'ok'    => $htaccessRoutesPublic,
    ];
}

if ($modRewrite !== null) {
    $checks[] = ['label' => 'mod_rewrite', 'ok' => $modRewrite];
}

$runtimeMissing = 0;
foreach ($runtimeDirs as $rel) {
    $p = $currentPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (! is_dir($p) || ! is_writable($p)) {
        $runtimeMissing++;
    }
}

/**
 * recommended: suggested for detected server
 * available: can be applied now (file missing / dirs need fix + writable)
 *
 * @var array<string, array{id:string,label:string,desc:string,available:bool,recommended:bool,exists:bool,group:string}>
 */
$autoFixes = [];

$autoFixes['root_htaccess'] = [
    'id'          => 'root_htaccess',
    'label'       => $t('fixes.root_htaccess.label'),
    'desc'        => $t('fixes.root_htaccess.desc'),
    'available'   => $rootWritable && ! $htaccessExists,
    'recommended' => in_array($serverType, ['apache', 'litespeed', 'unknown'], true) && ! $htaccessExists,
    'exists'      => $htaccessExists,
    'group'       => 'bridge',
];

$autoFixes['root_webconfig'] = [
    'id'          => 'root_webconfig',
    'label'       => $t('fixes.root_webconfig.label'),
    'desc'        => $t('fixes.root_webconfig.desc'),
    'available'   => $rootWritable && ! file_exists($webConfigPath),
    'recommended' => $serverType === 'iis' && ! file_exists($webConfigPath),
    'exists'      => file_exists($webConfigPath),
    'group'       => 'bridge',
];

$autoFixes['public_htaccess'] = [
    'id'          => 'public_htaccess',
    'label'       => $t('fixes.public_htaccess.label'),
    'desc'        => $t('fixes.public_htaccess.desc'),
    'available'   => $publicWritable && ! file_exists($publicHtPath),
    'recommended' => in_array($serverType, ['apache', 'litespeed', 'unknown', 'iis'], true)
        && ! file_exists($publicHtPath),
    'exists'      => file_exists($publicHtPath),
    'group'       => 'bridge',
];

$autoFixes['runtime_dirs'] = [
    'id'          => 'runtime_dirs',
    'label'       => $t('fixes.runtime_dirs.label'),
    'desc'        => $t('fixes.runtime_dirs.desc'),
    'available'   => $rootWritable && $runtimeMissing > 0,
    'recommended' => $runtimeMissing > 0,
    'exists'      => $runtimeMissing === 0,
    'group'       => 'runtime',
];

$autoFixes['nginx_snippet'] = [
    'id'          => 'nginx_snippet',
    'label'       => $t('fixes.nginx_snippet.label'),
    'desc'        => $t('fixes.nginx_snippet.desc'),
    'available'   => $rootWritable && ! file_exists($nginxExPath),
    'recommended' => $serverType === 'nginx' && ! file_exists($nginxExPath),
    'exists'      => file_exists($nginxExPath),
    'group'       => 'snippet',
];

$autoFixes['caddy_snippet'] = [
    'id'          => 'caddy_snippet',
    'label'       => $t('fixes.caddy_snippet.label'),
    'desc'        => $t('fixes.caddy_snippet.desc'),
    'available'   => $rootWritable && ! file_exists($caddyExPath),
    'recommended' => $serverType === 'caddy' && ! file_exists($caddyExPath),
    'exists'      => file_exists($caddyExPath),
    'group'       => 'snippet',
];

$autoFixes['router_php'] = [
    'id'          => 'router_php',
    'label'       => $t('fixes.router_php.label'),
    'desc'        => $t('fixes.router_php.desc'),
    'available'   => $rootWritable && ! file_exists($routerPath),
    'recommended' => $isCliServer && ! file_exists($routerPath),
    'exists'      => file_exists($routerPath),
    'group'       => 'bridge',
];

$availableFixIds = array_values(array_map(
    static fn (array $f): string => $f['id'],
    array_filter($autoFixes, static fn (array $f): bool => $f['available'])
));
$recommendedFixIds = array_values(array_map(
    static fn (array $f): string => $f['id'],
    array_filter($autoFixes, static fn (array $f): bool => $f['available'] && $f['recommended'])
));

// One-click set: ONLY fixes that the currently-running server applies live, without a
// restart. Writing .htaccess (Apache/LiteSpeed, mod_rewrite on) or web.config (IIS) takes
// effect on the next request. router.php / config snippets do NOT — they need a manual
// restart or an edit of the real server config, so they must never be sold as "one click".
$oneClickFixIds = [];
if (in_array($serverType, ['apache', 'litespeed', 'unknown'], true) && $modRewrite !== false) {
    foreach (['root_htaccess', 'public_htaccess'] as $liveId) {
        if (in_array($liveId, $availableFixIds, true)) {
            $oneClickFixIds[] = $liveId;
        }
    }
} elseif ($serverType === 'iis') {
    foreach (['root_webconfig', 'public_htaccess'] as $liveId) {
        if (in_array($liveId, $availableFixIds, true)) {
            $oneClickFixIds[] = $liveId;
        }
    }
}

// PHP built-in / cli-server can't be fixed by any file we write — it must be restarted.
$needsRestart = $isCliServer;

$htaccessIgnoredHint = $htaccessExists && $htaccessRoutesPublic
    && in_array($serverType, ['apache', 'litespeed', 'unknown'], true);

// --- Brand icons (inline, no CDN) --------------------------------------------

$icons = [
    'apache'  => 'M17.805 2.197v.066h.156v.44h.072v-.44h.156v-.066zm.9 0l-.175.353-.172-.353h-.087v.506h.067V2.3l.172.35h.045l.172-.35v.404h.066v-.506zm-4.257 1c-.204.31-.424.66-.66 1.06l-.04.062a44.457 44.457 0 00-1.265 2.29c-.187.36-.38.742-.577 1.146l2.267-.25c.66-.302.955-.578 1.242-.976a15.5 15.5 0 00.23-.342c.23-.363.46-.763.663-1.16.197-.386.37-.767.505-1.11.083-.22.15-.422.198-.6.042-.158.074-.307.1-.45-.884.15-1.965.295-2.668.33zM11.894 7.78l-.077.16c-.078.16-.157.32-.236.488-.086.18-.172.364-.26.552l-.132.287a75.265 75.265 0 00-1.427 3.3c-.163.397-.327.807-.493 1.23-.15.38-.297.765-.45 1.164l-.02.06c-.15.396-.3.802-.453 1.22l-.01.027.72-.08a.213.213 0 01-.042-.006c.863-.106 2.01-.75 2.75-1.547.342-.367.652-.8.94-1.306.213-.377.413-.795.604-1.258.168-.405.328-.843.48-1.318-.196.105-.423.18-.673.235a2.184 2.184 0 01-.273.046c.806-.31 1.314-.905 1.683-1.64a2.816 2.816 0 01-.968.428c-.06.012-.116.022-.174.03l-.043.006h.002c.278-.118.514-.248.718-.403a2.571 2.571 0 00.637-.698l.063-.104.077-.154a8.107 8.107 0 00.367-.85l.03-.088a3.04 3.04 0 00.123-.463.733.733 0 01-.094.065c-.243.145-.66.277-.996.34l.663-.074-.664.073h-.017l-.1.017c.006-.003.01-.006.017-.008l-2.265.25-.013.022zM8.27 16.45c-.117.323-.236.654-.355.992l-.005.015c-.016.046-.032.094-.05.142-.08.227-.15.432-.31.9.264.12.475.435.675.793a1.44 1.44 0 00-.466-.99c1.293.06 2.41-.27 2.99-1.217.05-.084.096-.173.14-.268-.26.333-.59.474-1.2.44 0 0-.004 0-.005.002l.004-.002c.9-.404 1.354-.79 1.754-1.433.094-.153.186-.32.28-.503-.788.81-1.702 1.04-2.664.865l-.72.078a6.43 6.43 0 00-.067.183zM15.42.112c-.376.222-1 .85-1.748 1.763l.686 1.294c.48-.687.97-1.307 1.462-1.836l.058-.062c-.02.02-.04.04-.057.062-.16.176-.644.74-1.375 1.863.703-.035 1.784-.18 2.666-.33.262-1.47-.258-2.142-.258-2.142s-.66-1.07-1.436-.61zm-3.084 6.402a40.253 40.253 0 011.306-2.26l.04-.064c.224-.352.45-.693.677-1.02l-.685-1.293-.157.192c-.197.245-.403.51-.613.79a39.853 39.853 0 00-2.016 2.97l-.022.038.893 1.763c.19-.378.38-.752.575-1.118zm-3.73 8.32c.158-.406.319-.81.483-1.225.156-.394.32-.79.484-1.19a91.133 91.133 0 011.6-3.604l.205-.424c.12-.243.237-.485.36-.724a.125.125 0 01.02-.04l-.895-1.763-.044.07c-.207.34-.414.687-.617 1.042a38.056 38.056 0 00-1.092 2.04l-.094.193a24.573 24.573 0 00-1.258 3.087 18.492 18.492 0 00-.52 1.997l.896 1.77c.117-.317.24-.638.364-.963zm-1.376-.476a13.38 13.38 0 00-.234 1.692c0 .02-.004.04-.005.06-.28-.45-1.03-.888-1.026-.884.537.778.944 1.55 1.005 2.31-.29.058-.684-.027-1.14-.195.475.436.83.556.97.588-.434.03-.89.328-1.346.67.668-.27 1.21-.38 1.596-.29-.61 1.74-1.23 3.655-1.843 5.69a.538.538 0 00.364-.354c.11-.368.84-2.786 1.978-5.965l.097-.27.028-.078c.12-.332.246-.672.374-1.02l.09-.237v-.004L7.24 14.3c-.003.02-.01.04-.012.06z',
    'nginx'   => 'M12 0L1.605 6v12L12 24l10.395-6V6L12 0zm6 16.59c0 .705-.646 1.29-1.529 1.29-.631 0-1.351-.255-1.801-.81l-6-7.141v6.66c0 .721-.57 1.29-1.274 1.29H7.32c-.721 0-1.29-.6-1.29-1.29V7.41c0-.705.63-1.29 1.5-1.29.646 0 1.38.255 1.83.81l5.97 7.141V7.41c0-.721.6-1.29 1.29-1.29h.075c.72 0 1.29.6 1.29 1.29v9.18H18z',
    'caddy'   => 'M11.094.47c-.842 0-1.696.092-2.552.288a11.37 11.37 0 0 0-4.87 2.423 10.632 10.632 0 0 0-2.36 2.826A10.132 10.132 0 0 0 .305 8.582c-.398 1.62-.4 3.336-.043 5.048.085.405.183.809.31 1.212a11.85 11.85 0 0 0 1.662 3.729 3.273 3.273 0 0 0-.086.427 3.323 3.323 0 0 0 2.848 3.71 3.279 3.279 0 0 0 1.947-.346c1.045.51 2.17.864 3.339 1.04a11.66 11.66 0 0 0 4.285-.155 11.566 11.566 0 0 0 4.936-2.485 10.643 10.643 0 0 0 2.352-2.894 11.164 11.164 0 0 0 1.356-4.424 11.214 11.214 0 0 0-.498-4.335c.175-.077.338-.175.486-.293a.444.444 89.992 0 0 .001 0c.402-.322.693-.794.777-1.342a2.146 2.146 0 0 0-1.79-2.434 2.115 2.115 0 0 0-1.205.171c-.038-.043-.078-.086-.113-.13a11.693 11.693 0 0 0-3.476-2.93 13.348 13.348 0 0 0-1.76-.81 13.55 13.55 0 0 0-2.06-.613A12.121 12.121 0 0 0 11.093.47Zm.714.328c.345-.004.688.01 1.028.042a9.892 9.892 0 0 1 2.743.639c.984.39 1.89.958 2.707 1.632.803.662 1.502 1.45 2.091 2.328.026.039.048.08.07.12a2.12 2.12 0 0 0-.435 2.646c-.158.114-.97.692-1.634 1.183-.414.308-.733.557-.733.557l.581.68s.296-.276.665-.638c.572-.562 1.229-1.233 1.395-1.403a2.122 2.122 0 0 0 1.907.677 11.229 11.229 0 0 1-.013 4.046 11.41 11.41 0 0 1-1.475 3.897 12.343 12.343 0 0 1-2.079 2.587c-1.19 1.125-2.633 2.022-4.306 2.531a10.826 10.826 0 0 1-3.973.484 11.04 11.04 0 0 1-3.057-.652 3.304 3.304 0 0 0 1.417-2.294 3.275 3.275 0 0 0-.294-1.842c.18-.162.403-.363.656-.6 1.015-.955 2.353-2.303 2.353-2.303l-.47-.599s-1.63.972-2.801 1.728c-.307.198-.573.378-.777.517a3.273 3.273 0 0 0-1.516-.611c-1.507-.198-2.927.672-3.487 2.017a10.323 10.323 0 0 1-.695-1.078A10.92 10.92 0 0 1 .728 14.8a10.35 10.35 0 0 1-.2-1.212c-.164-1.653.103-3.258.629-4.754a12.95 12.95 0 0 1 1.087-2.288c.57-.968 1.248-1.872 2.069-2.656A11.013 11.013 0 0 1 11.808.797Zm-.147 3.257a3.838 3.838 0 0 0-3.82 3.82v2.36h-.94c-.751 0-1.377.625-1.377 1.377v3.8h1.46v-3.718h9.354v6.264H10.02v1.46h6.4c.751 0 1.377-.625 1.377-1.377v-6.43c0-.751-.626-1.377-1.377-1.377h-.94v-2.36a3.838 3.838 0 0 0-3.82-3.819zm0 1.46a2.371 2.371 0 0 1 2.36 2.36v2.36H9.3v-2.36a2.372 2.372 0 0 1 2.36-2.36zm10.141.392a1.253 1.253 0 0 1 1.296 1.434c-.049.319-.217.59-.453.78-.266.213-.61.318-.968.264a1.253 1.253 0 0 1-1.045-1.42 1.255 1.255 0 0 1 1.17-1.058zM5.384 17.425a2.02 2.02 0 0 1 1.917 1.298c.116.3.159.628.114.967a2.015 2.015 0 0 1-2.249 1.728 2.016 2.016 0 0 1-1.727-2.25 2.017 2.017 0 0 1 1.945-1.743z',
    'docker'  => 'M13.983 11.078h2.119a.186.186 0 00.186-.185V9.006a.186.186 0 00-.186-.186h-2.119a.185.185 0 00-.185.185v1.888c0 .102.083.185.185.185m-2.954-5.43h2.118a.186.186 0 00.186-.186V3.574a.186.186 0 00-.186-.185h-2.118a.185.185 0 00-.185.185v1.888c0 .102.082.185.185.185m0 2.716h2.118a.187.187 0 00.186-.186V6.29a.186.186 0 00-.186-.185h-2.118a.185.185 0 00-.185.185v1.887c0 .102.082.185.185.186m-2.93 0h2.12a.186.186 0 00.184-.186V6.29a.185.185 0 00-.185-.185H8.1a.185.185 0 00-.185.185v1.887c0 .102.083.185.185.186m-2.964 0h2.119a.186.186 0 00.185-.186V6.29a.185.185 0 00-.185-.185H5.136a.186.186 0 00-.186.185v1.887c0 .102.084.185.186.186m5.893 2.715h2.118a.186.186 0 00.186-.185V9.006a.186.186 0 00-.186-.186h-2.118a.185.185 0 00-.185.185v1.888c0 .102.082.185.185.185m-2.93 0h2.12a.185.185 0 00.184-.185V9.006a.185.185 0 00-.184-.186h-2.12a.185.185 0 00-.184.185v1.888c0 .102.083.185.185.185m-2.964 0h2.119a.185.185 0 00.185-.185V9.006a.185.185 0 00-.184-.186h-2.12a.186.186 0 00-.186.186v1.887c0 .102.084.185.186.185m-2.92 0h2.12a.185.185 0 00.184-.185V9.006a.185.185 0 00-.184-.186h-2.12a.185.185 0 00-.184.185v1.888c0 .102.082.185.185.185M23.763 9.89c-.065-.051-.672-.51-1.954-.51-.338.001-.676.03-1.01.087-.248-1.7-1.653-2.53-1.716-2.566l-.344-.199-.226.327c-.284.438-.49.922-.612 1.43-.23.97-.09 1.882.403 2.661-.595.332-1.55.413-1.744.42H.751a.751.751 0 00-.75.748 11.376 11.376 0 00.692 4.062c.545 1.428 1.355 2.48 2.41 3.124 1.18.723 3.1 1.137 5.275 1.137.983.003 1.963-.086 2.93-.266a12.248 12.248 0 003.823-1.389c.98-.567 1.86-1.288 2.61-2.136 1.252-1.418 1.998-2.997 2.553-4.4h.221c1.372 0 2.215-.549 2.68-1.009.309-.293.55-.65.707-1.046l.098-.288Z',
    'plesk'   => 'M6.102 7.021v7.353h.736V7.02zm13.655.01v7.343h.735V7.032zm.735 4.633l2.479 2.71h1.019l-2.574-2.731L24 9.122h-.987zm-4.008-2.636c-.536 0-.972.125-1.31.378-.337.252-.505.609-.505 1.07 0 .26.049.474.148.642.1.168.226.306.38.415.154.108.328.198.522.267.194.07.39.134.59.19.175.049.342.1.5.152.158.052.297.117.418.194.12.077.216.17.286.278.07.109.104.244.104.405 0 .21-.095.388-.286.535-.19.147-.484.221-.88.221-.609 0-1.104-.245-1.485-.735l-.572.504c.286.315.59.54.913.678.322.136.693.204 1.11.204.272 0 .527-.033.766-.1a1.89 1.89 0 00.621-.294c.176-.13.316-.288.419-.478.102-.189.153-.402.153-.64 0-.26-.051-.474-.153-.646a1.46 1.46 0 00-.402-.436 2.284 2.284 0 00-.545-.289 13.019 13.019 0 00-.594-.205c-.161-.049-.317-.1-.467-.152a2.013 2.013 0 01-.397-.184.923.923 0 01-.275-.252.598.598 0 01-.104-.357c0-.203.075-.371.225-.504.15-.133.413-.2.787-.2.293 0 .546.055.759.163.213.109.41.278.594.51l.011.01.54-.494c-.272-.315-.556-.535-.853-.661a2.586 2.586 0 00-1.018-.19zm-14.688.041c-.588 0-1.187.095-1.796.284v7.626h.725v-2.72c.182.048.364.087.546.115a3.539 3.539 0 001.586-.11c.336-.102.635-.261.898-.478.263-.217.474-.494.636-.83.16-.336.241-.739.241-1.208 0-.385-.067-.742-.2-1.071a2.42 2.42 0 00-.572-.851 2.636 2.636 0 00-.898-.557c-.35-.133-.739-.2-1.166-.2zm8.886 0c-.322 0-.627.055-.914.163-.287.11-.54.275-.756.5a2.391 2.391 0 00-.515.845c-.126.34-.189.74-.189 1.202 0 .35.052.683.157.998.106.315.263.596.473.84.21.246.473.44.788.583.315.144.683.216 1.103.216.455 0 .844-.068 1.166-.205.322-.137.605-.338.85-.604l-.44-.462c-.204.224-.431.387-.683.488a2.226 2.226 0 01-.84.153c-.554 0-.992-.175-1.314-.526-.322-.35-.493-.822-.514-1.417h3.939c.013-.904-.176-1.592-.568-2.064-.392-.473-.973-.71-1.743-.71zm.031.62c.26 0 .487.04.683.121.196.08.355.187.478.32.122.133.217.295.284.484.066.189.1.392.1.609H9.074a2.126 2.126 0 01.494-1.103c.111-.126.264-.23.456-.31.193-.08.422-.12.688-.12zM1.86 9.7c.616 0 1.094.188 1.434.563.34.374.51.866.51 1.475 0 .659-.185 1.165-.552 1.518-.368.354-.863.53-1.486.53-.168 0-.342-.018-.52-.057a4.836 4.836 0 01-.52-.142V9.868c.182-.063.367-.107.557-.132.189-.024.38-.036.577-.036zm2.377 6.588v.692H8.66v-.692z',
    'cpanel'  => 'M4.586 9.346a.538.538 0 00-.34.113.561.561 0 00-.197.299L2.74 14.654h.922a.528.528 0 00.332-.113.561.561 0 00.2-.291l.968-3.604h.744a.677.677 0 01.317.077.703.703 0 01.24.199.732.732 0 01.129.281.65.65 0 01-.01.326.698.698 0 01-.676.526h-.385a.538.538 0 00-.337.113.561.561 0 00-.2.291l-.24.896h1.201a1.939 1.939 0 001.62-.867 1.988 1.988 0 00.265-.586l.027-.1a1.854 1.854 0 00.026-.907 1.973 1.973 0 00-1.031-1.34 1.875 1.875 0 00-.88-.21H4.587zm18.447 0a.401.401 0 00-.25.082.377.377 0 00-.14.217l-1.334 5.01a1.7 1.7 0 00.57-.096 1.806 1.806 0 00.496-.266 1.74 1.74 0 00.385-.408 1.648 1.648 0 00.234-.531l.996-3.696a.23.23 0 00-.045-.217.246.246 0 00-.2-.095h-.712zM8.381 10.643l-.133.503a.564.564 0 00-.006.26.544.544 0 00.1.221.552.552 0 00.185.154.53.53 0 00.252.06h2.157a.101.101 0 01.084.038.098.098 0 01.015.088l-.02.072-.324 1.201-.013.055a.172.172 0 01-.067.105.205.205 0 01-.127.04H9.178a.147.147 0 01-.12-.057.136.136 0 01-.027-.13c.022-.074.071-.112.147-.112h.808a.53.53 0 00.332-.112.564.564 0 00.2-.293l.132-.498H8.84a1.131 1.131 0 00-.38.065 1.152 1.152 0 00-.323.176 1.194 1.194 0 00-.256.271 1.052 1.052 0 00-.156.346l-.028.1a1.095 1.095 0 00-.013.533 1.203 1.203 0 00.212.464 1.141 1.141 0 00.918.453l2.157.006a.899.899 0 00.875-.67l.525-1.95a1.101 1.101 0 00.01-.514 1.114 1.114 0 00-.205-.444 1.149 1.149 0 00-.377-.312 1.048 1.048 0 00-.498-.12H8.38zm-6.397.01a1.924 1.924 0 00-.638.107 1.989 1.989 0 00-.553.295 1.962 1.962 0 00-.7 1.045l-.027.1a1.936 1.936 0 00-.023.905 1.955 1.955 0 00.361.786 1.986 1.986 0 00.668.554 1.875 1.875 0 00.88.21h.464l.266-.983a.23.23 0 00-.043-.215.239.239 0 00-.198-.096h-.423a.702.702 0 01-.319-.074.67.67 0 01-.24-.195.732.732 0 01-.127-.281.706.706 0 01.01-.34.73.73 0 01.256-.377.675.675 0 01.42-.14h.697a.538.538 0 00.338-.114.561.561 0 00.199-.297l.232-.89h-1.5zm11.08 0l-.982 3.689a.23.23 0 00.045.217.238.238 0 00.195.095h.711a.413.413 0 00.248-.08.363.363 0 00.143-.21l.644-2.41h.745a.678.678 0 01.318.075.708.708 0 01.238.2.735.735 0 01.129.28.65.65 0 01-.01.327l-.398 1.506a.243.243 0 00.24.312h.713a.403.403 0 00.244-.08.366.366 0 00.143-.213l.332-1.248a1.897 1.897 0 00.029-.908 1.955 1.955 0 00-.361-.79 1.987 1.987 0 00-.668-.554 1.889 1.889 0 00-.885-.209h-1.813zm5.793 0a1.458 1.458 0 00-.488.081 1.489 1.489 0 00-.752.58 1.493 1.493 0 00-.205.454l-.406 1.505a1.018 1.018 0 00-.016.508 1.139 1.139 0 00.205.446 1.095 1.095 0 00.377.312 1.071 1.071 0 00.498.115h2.502a.528.528 0 00.332-.113.561.561 0 00.2-.291l.21-.791h-2.748a.2.2 0 01-.191-.252l.299-1.127a.34.34 0 01.113-.162.281.281 0 01.18-.064h1.232a.153.153 0 01.147.193l-.026.1c-.022.075-.071.113-.146.113h-.81a.538.538 0 00-.339.111.526.526 0 00-.191.293l-.133.49h2.004a.887.887 0 00.547-.181.864.864 0 00.32-.483l.12-.45a1.11 1.11 0 00.013-.513 1.076 1.076 0 00-.203-.443 1.146 1.146 0 00-.375-.313 1.047 1.047 0 00-.498-.119h-1.772Z',
    'php'     => 'M7.01 10.207h-.944l-.515 2.648h.838c.556 0 .97-.105 1.242-.314.272-.21.455-.559.55-1.049.092-.47.05-.802-.124-.995-.175-.193-.523-.29-1.047-.29zM12 5.688C5.373 5.688 0 8.514 0 12s5.373 6.313 12 6.313S24 15.486 24 12c0-3.486-5.373-6.312-12-6.312zm-3.26 7.451c-.261.25-.575.438-.917.551-.336.108-.765.164-1.285.164H5.357l-.327 1.681H3.652l1.23-6.326h2.65c.797 0 1.378.209 1.744.628.366.418.476 1.002.33 1.752a2.836 2.836 0 0 1-.305.847c-.143.255-.33.49-.561.703zm4.024.715l.543-2.799c.063-.318.039-.536-.068-.651-.107-.116-.336-.174-.687-.174H11.46l-.704 3.625H9.388l1.23-6.327h1.367l-.327 1.682h1.218c.767 0 1.295.134 1.586.401s.378.7.263 1.299l-.572 2.944h-1.389zm7.597-2.265a2.782 2.782 0 0 1-.305.847c-.143.255-.33.49-.561.703a2.44 2.44 0 0 1-.917.551c-.336.108-.765.164-1.286.164h-1.18l-.327 1.682h-1.378l1.23-6.326h2.649c.797 0 1.378.209 1.744.628.366.417.477 1.001.331 1.751zM17.766 10.207h-.943l-.516 2.648h.838c.557 0 .971-.105 1.242-.314.272-.21.455-.559.551-1.049.092-.47.049-.802-.125-.995s-.524-.29-1.047-.29z',
    'windows' => 'M0 0v11.408h11.408V0zm12.594 0v11.408H24V0zM0 12.594V24h11.408V12.594zm12.594 0V24H24V12.594z',
    'linux'   => 'M12.504 0c-.155 0-.315.008-.48.021-4.226.333-3.105 4.807-3.17 6.298-.076 1.092-.3 1.953-1.05 3.02-.885 1.051-2.127 2.75-2.716 4.521-.278.832-.41 1.684-.287 2.489a.424.424 0 00-.11.135c-.26.268-.45.6-.663.839-.199.199-.485.267-.797.4-.313.136-.658.269-.864.68-.09.189-.136.394-.132.602 0 .199.027.4.055.536.058.399.116.728.04.97-.249.68-.28 1.145-.106 1.484.174.334.535.47.94.601.81.2 1.91.135 2.774.6.926.466 1.866.67 2.616.47.526-.116.97-.464 1.208-.946.587-.003 1.23-.269 2.26-.334.699-.058 1.574.267 2.577.2.025.134.063.198.114.333l.003.003c.391.778 1.113 1.132 1.884 1.071.771-.06 1.592-.536 2.257-1.306.631-.765 1.683-1.084 2.378-1.503.348-.199.629-.469.649-.853.023-.4-.2-.811-.714-1.376v-.097l-.003-.003c-.17-.2-.25-.535-.338-.926-.085-.401-.182-.786-.492-1.046h-.003c-.059-.054-.123-.067-.188-.135a.357.357 0 00-.19-.064c.431-1.278.264-2.55-.173-3.694-.533-1.41-1.465-2.638-2.175-3.483-.796-1.005-1.576-1.957-1.56-3.368.026-2.152.236-6.133-3.544-6.139zm.529 3.405h.013c.213 0 .396.062.584.198.19.135.33.332.438.533.105.259.158.459.166.724 0-.02.006-.04.006-.06v.105a.086.086 0 01-.004-.021l-.004-.024a1.807 1.807 0 01-.15.706.953.953 0 01-.213.335.71.71 0 00-.088-.042c-.104-.045-.198-.064-.284-.133a1.312 1.312 0 00-.22-.066c.05-.06.146-.133.183-.198.053-.128.082-.264.088-.402v-.02a1.21 1.21 0 00-.061-.4c-.045-.134-.101-.2-.183-.333-.084-.066-.167-.132-.267-.132h-.016c-.093 0-.176.03-.262.132a.8.8 0 00-.205.334 1.18 1.18 0 00-.09.4v.019c.002.089.008.179.02.267-.193-.067-.438-.135-.607-.202a1.635 1.635 0 01-.018-.2v-.02a1.772 1.772 0 01.15-.768c.082-.22.232-.406.43-.533a.985.985 0 01.594-.2zm-2.962.059h.036c.142 0 .27.048.399.135.146.129.264.288.344.465.09.199.14.4.153.667v.004c.007.134.006.2-.002.266v.08c-.03.007-.056.018-.083.024-.152.055-.274.135-.393.2.012-.09.013-.18.003-.267v-.015c-.012-.133-.04-.2-.082-.333a.613.613 0 00-.166-.267.248.248 0 00-.183-.064h-.021c-.071.006-.13.04-.186.132a.552.552 0 00-.12.27.944.944 0 00-.023.33v.015c.012.135.037.2.08.334.046.134.098.2.166.268.01.009.02.018.034.024-.07.057-.117.07-.176.136a.304.304 0 01-.131.068 2.62 2.62 0 01-.275-.402 1.772 1.772 0 01-.155-.667 1.759 1.759 0 01.08-.668 1.43 1.43 0 01.283-.535c.128-.133.26-.2.418-.2zm1.37 1.706c.332 0 .733.065 1.216.399.293.2.523.269 1.052.468h.003c.255.136.405.266.478.399v-.131a.571.571 0 01.016.47c-.123.31-.516.643-1.063.842v.002c-.268.135-.501.333-.775.465-.276.135-.588.292-1.012.267a1.139 1.139 0 01-.448-.067 3.566 3.566 0 01-.322-.198c-.195-.135-.363-.332-.612-.465v-.005h-.005c-.4-.246-.616-.512-.686-.71-.07-.268-.005-.47.193-.6.224-.135.38-.271.483-.336.104-.074.143-.102.176-.131h.002v-.003c.169-.202.436-.47.839-.601.139-.036.294-.065.466-.065zm2.8 2.142c.358 1.417 1.196 3.475 1.735 4.473.286.534.855 1.659 1.102 3.024.156-.005.33.018.513.064.646-1.671-.546-3.467-1.089-3.966-.22-.2-.232-.335-.123-.335.59.534 1.365 1.572 1.646 2.757.13.535.16 1.104.021 1.67.067.028.135.06.205.067 1.032.534 1.413.938 1.23 1.537v-.043c-.06-.003-.12 0-.18 0h-.016c.151-.467-.182-.825-1.065-1.224-.915-.4-1.646-.336-1.77.465-.008.043-.013.066-.018.135-.068.023-.139.053-.209.064-.43.268-.662.669-.793 1.187-.13.533-.17 1.156-.205 1.869v.003c-.02.334-.17.838-.319 1.35-1.5 1.072-3.58 1.538-5.348.334a2.645 2.645 0 00-.402-.533 1.45 1.45 0 00-.275-.333c.182 0 .338-.03.465-.067a.615.615 0 00.314-.334c.108-.267 0-.697-.345-1.163-.345-.467-.931-.995-1.788-1.521-.63-.4-.986-.87-1.15-1.396-.165-.534-.143-1.085-.015-1.645.245-1.07.873-2.11 1.274-2.763.107-.065.037.135-.408.974-.396.751-1.14 2.497-.122 3.854a8.123 8.123 0 01.647-2.876c.564-1.278 1.743-3.504 1.836-5.268.048.036.217.135.289.202.218.133.38.333.59.465.21.201.477.335.876.335.039.003.075.006.11.006.412 0 .73-.134.997-.268.29-.134.52-.334.74-.4h.005c.467-.135.835-.402 1.044-.7zm2.185 8.958c.037.6.343 1.245.882 1.377.588.134 1.434-.333 1.791-.765l.211-.01c.315-.007.577.01.847.268l.003.003c.208.199.305.53.391.876.085.4.154.78.409 1.066.486.527.645.906.636 1.14l.003-.007v.018l-.003-.012c-.015.262-.185.396-.498.595-.63.401-1.746.712-2.457 1.57-.618.737-1.37 1.14-2.036 1.191-.664.053-1.237-.2-1.574-.898l-.005-.003c-.21-.4-.12-1.025.056-1.69.176-.668.428-1.344.463-1.897.037-.714.076-1.335.195-1.814.12-.465.308-.797.641-.984l.045-.022zm-10.814.049h.01c.053 0 .105.005.157.014.376.055.706.333 1.023.752l.91 1.664.003.003c.243.533.754 1.064 1.189 1.637.434.598.77 1.131.729 1.57v.006c-.057.744-.48 1.148-1.125 1.294-.645.135-1.52.002-2.395-.464-.968-.536-2.118-.469-2.857-.602-.369-.066-.61-.2-.723-.4-.11-.2-.113-.602.123-1.23v-.004l.002-.003c.117-.334.03-.752-.027-1.118-.055-.401-.083-.71.043-.94.16-.334.396-.4.69-.533.294-.135.64-.202.915-.47h.002v-.002c.256-.268.445-.601.668-.838.19-.201.38-.336.663-.336zm7.159-9.074c-.435.201-.945.535-1.488.535-.542 0-.97-.267-1.28-.466-.154-.134-.28-.268-.373-.335-.164-.134-.144-.333-.074-.333.109.016.129.134.199.2.096.066.215.2.36.333.292.2.68.467 1.167.467.485 0 1.053-.267 1.398-.466.195-.135.445-.334.648-.467.156-.136.149-.267.279-.267.128.016.034.134-.147.332a8.097 8.097 0 01-.69.468zm-1.082-1.583V5.64c-.006-.02.013-.042.029-.05.074-.043.18-.027.26.004.063 0 .16.067.15.135-.006.049-.085.066-.135.066-.055 0-.092-.043-.141-.068-.052-.018-.146-.008-.163-.065zm-.551 0c-.02.058-.113.049-.166.066-.047.025-.086.068-.14.068-.05 0-.13-.02-.136-.068-.01-.066.088-.133.15-.133.08-.031.184-.047.259-.005.019.009.036.03.03.05v.02h.003z',
    'apple'   => 'M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701',
    // generic bolt for LiteSpeed / unknown
    'bolt'    => 'M13 2L3 14h7l-1 8 10-12h-7l1-8z',
    'xampp'   => 'M16.792,11.923c0.113,0.043,0.226,0.079,0.334,0.128c0.45,0.203,0.715,0.553,0.748,1.044 c0.041,0.634,0.044,1.271,0.002,1.905c-0.049,0.732-0.725,1.292-1.483,1.271c-0.735-0.021-1.369-0.62-1.397-1.341 c-0.017-0.441-0.003-0.884-0.006-1.326c-0.001-0.239-0.003-0.242-0.245-0.243c-1.363-0.001-2.726,0.008-4.089-0.003 c-0.888-0.007-1.421,0.482-1.471,1.46c-0.019,0.38-0.1,0.727-0.357,1.018c-0.397,0.451-0.898,0.601-1.472,0.466 c-0.554-0.131-0.867-0.522-1.035-1.048c-0.117-0.367-0.056-0.737,0.012-1.094c0.341-1.797,1.366-3.006,3.125-3.555 c0.357-0.112,0.731-0.166,1.105-0.166c0.94,0.001,1.881,0.001,2.821-0.001c0.128,0,0.257-0.012,0.385-0.021 c0.702-0.051,1.166-0.511,1.22-1.352c0.004-0.064,0-0.129,0.001-0.193c0.011-0.788,0.605-1.396,1.393-1.425 c0.787-0.029,1.438,0.527,1.493,1.318c0.076,1.083-0.265,2.046-0.913,2.907C16.903,11.751,16.819,11.816,16.792,11.923z M8.249,10.436c-0.258-0.008-0.571,0.018-0.882-0.035c-0.536-0.09-0.876-0.39-1.02-0.916C6.19,8.912,6.25,8.388,6.698,7.96 C7.154,7.526,7.694,7.4,8.285,7.645c0.52,0.216,0.859,0.731,0.89,1.293C9.2,9.382,9.178,9.828,9.182,10.272 c0.001,0.116-0.043,0.167-0.161,0.165C8.781,10.434,8.542,10.436,8.249,10.436z M21.682,0H2.318C1.102,0,0.116,0.986,0.116,2.202 v19.317c0,1.37,1.111,2.481,2.481,2.481h18.807c1.37,0,2.481-1.111,2.481-2.481V2.202C23.884,0.986,22.898,0,21.682,0z M20.125,12.473c0.519,0.804,0.733,1.69,0.677,2.657c-0.108,1.886-1.413,3.474-3.25,3.916c-2.585,0.623-4.566-0.923-5.233-2.794 c-0.109-0.304-0.16-0.622-0.224-0.985c-0.068,0.414-0.115,0.789-0.264,1.134c-0.697,1.617-1.884,2.603-3.665,2.799 c-2.104,0.232-4.048-1.067-4.632-3.084c-0.25-0.863-0.175-1.747-0.068-2.625c0.08-0.653,0.321-1.268,0.632-1.848 c0.057-0.106,0.057-0.184-0.01-0.285c-0.561-0.845-0.779-1.777-0.7-2.784C3.43,8.035,3.56,7.52,3.805,7.038 C4.52,5.626,6.09,4.427,8.193,4.626c1.849,0.175,3.562,1.77,3.83,3.564c0.013,0.09,0.039,0.178,0.068,0.311 c0.044-0.241,0.076-0.439,0.118-0.636c0.344-1.63,1.94-3.335,4.201-3.357c2.292-0.021,3.99,1.776,4.31,3.446 c0.17,0.888,0.089,1.776-0.103,2.663c-0.112,0.517-0.31,1.008-0.524,1.492C20.034,12.245,20.043,12.345,20.125,12.473z',
    'laragon' => 'M12.843.979c-2.12-.096-3.477 1.439-3.477 1.439C2.52 2.5.791 8.429.75 8.552l-.248.74c-2.268 8.78 3.889 12.22 3.889 12.22.188.091.375-.066.375-.066.5-.31.252-.53.252-.53-1.43-1.742-1.595-5.864-1.596-5.899-.64-.532-1.248-1.318-1.111-2.342 0 0 .084-.51.584-.197 0 0 1.186.644 2.123.83-.001 0 .476.043.5.177 0 0 .374 1.752-.78 2.32.745.437 1.465.85 1.465.85.124 1.263.81 5.32.81 5.32.064.797.906.954.906.954.483.172 4.12.062 4.12.062 1.014-.044 1.062-.953 1.062-.953.015-.545.03-3.62.03-3.62.096-.575.766-.5.766-.5.703-.03.688.454.688.454-.017.515.045 3.496.045 3.496.03.858.781 1.125.781 1.125.488 0 .828-.004 1.365 0 .252.002 1.473 0 1.473 0 .55-.307 1.377-.969 1.377-.969 5.868-4.91 4.135-11.9 4.135-11.9C22.93 5.88 17.792 5.1 17.792 5.1c-.582-1.811-1.643-2.682-1.643-2.682-1.222-1.015-2.343-1.396-3.306-1.44zm5.006 4.273s1.845 3.08-1.727 7.86c.001.001-2.94 4.116-8.232 1.223 1.084.523 5.536 2.312 8.375-1.98 0 0 2.632-3.437 1.584-7.103zM6.703 8.868s1.296.036 1.341 1.82c0 0-1.02-2.668-3.271-.2 0 0 .404-1.729 1.93-1.62z',
];

$brandColors = [
    'apache'    => '#d22128',
    'nginx'     => '#009639',
    'caddy'     => '#1f88c0',
    'litespeed' => '#3b82f6',
    'iis'       => '#5b5fc7',
    'unknown'   => '#8b8b93',
    'docker'    => '#2496ed',
    'plesk'     => '#52bbe6',
    'cpanel'    => '#ff6c2c',
    'php'       => '#777bb4',
    'windows'   => '#0078d4',
    'linux'     => '#d4a000',
    'apple'     => '#555555',
    'xampp'     => '#fb7a24',
    'laragon'   => '#0e83cd',
];

$serverIcons = [
    'apache'    => 'apache',
    'nginx'     => 'nginx',
    'caddy'     => 'caddy',
    'litespeed' => 'bolt',
    'iis'       => 'windows',
    'php'       => 'php',
    'unknown'   => 'bolt',
];

$osIcon = match ($osFamily) {
    'Windows' => 'windows',
    'Darwin'  => 'apple',
    default   => 'linux',
};

$icon = static function (string $slug, int $size = 14, ?string $color = null) use ($icons, $brandColors): string {
    $d = $icons[$slug] ?? $icons['bolt'];
    $fill = $color ?? ($brandColors[$slug] ?? 'currentColor');
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="' . $fill . '" aria-hidden="true"><path d="' . $d . '"/></svg>';
};

// --- Per-server guides -------------------------------------------------------

$guides = [
    'apache' => [
        'label' => $t('servers.apache.label'),
        'desc'  => $t('servers.apache.desc'),
        'file'  => $isWindows
            ? ($stackName === 'XAMPP' ? 'xampp\\apache\\conf\\httpd.conf' : 'apache\\conf\\httpd.conf')
            : '/etc/apache2/sites-available/000-default.conf',
        'code'    => "DocumentRoot \"{$publicPathFwd}\"\n<Directory \"{$publicPathFwd}\">\n    AllowOverride All\n    Require all granted\n</Directory>",
        'restart' => $isWindows
            ? $t('servers.apache.restart', ['stack' => $stackName ?? 'Windows'])
            : $t('servers.apache.restart_linux'),
    ],
    'nginx' => [
        'label' => $t('servers.nginx.label'),
        'desc'  => $t('servers.nginx.desc'),
        'file'  => $isWindows ? 'nginx\\conf\\nginx.conf' : '/etc/nginx/sites-available/default',
        'code'    => "server {\n    listen 80;\n    server_name _;\n\n    root {$publicPathFwd};\n    index index.php;\n\n    location / {\n        try_files \$uri \$uri/ /index.php?\$query_string;\n    }\n\n    location ~ \\.php$ {\n        fastcgi_pass " . ($isWindows ? '127.0.0.1:9000' : 'unix:/run/php/php-fpm.sock') . ";\n        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;\n        include fastcgi_params;\n    }\n}",
        'restart' => $isWindows ? $t('servers.nginx.restart_win') : $t('servers.nginx.restart'),
    ],
    'iis' => [
        'label' => $t('servers.iis.label'),
        'desc'  => $t('servers.iis.desc'),
        'file'  => $t('servers.iis.file'),
        'code'    => "Physical path:\n{$publicPath}\n\nPowerShell (admin):\nSet-ItemProperty \"IIS:\\Sites\\Default Web Site\" -Name physicalPath -Value \"{$publicPathEsc}\"",
        'restart' => $t('servers.iis.restart'),
    ],
    'caddy' => [
        'label' => $t('servers.caddy.label'),
        'desc'  => $t('servers.caddy.desc'),
        'file'  => '/etc/caddy/Caddyfile',
        'code'    => ":80 {\n    root * {$publicPathFwd}\n    php_fastcgi " . ($isWindows ? '127.0.0.1:9000' : 'unix//run/php/php-fpm.sock') . "\n    file_server\n}",
        'restart' => $t('servers.caddy.restart'),
    ],
    'litespeed' => [
        'label' => $t('servers.litespeed.label'),
        'desc'  => $t('servers.litespeed.desc'),
        'file'  => $t('servers.litespeed.file'),
        'code'    => "Document Root: {$publicPathFwd}",
        'restart' => $t('servers.litespeed.restart'),
    ],
    'php' => [
        'label' => $t('servers.php.label'),
        'desc'  => $t('servers.php.desc'),
        'file'  => $t('servers.php.file'),
        'code'    => 'php -S ' . ($isCliServer
            ? ($_SERVER['SERVER_NAME'] ?? '127.0.0.1') . ':' . ($_SERVER['SERVER_PORT'] ?? '8080')
            : '127.0.0.1:8080') . ' -t public',
        'restart' => $t('servers.php.restart'),
    ],
    'unknown' => [
        'label' => $t('servers.unknown.label'),
        'desc'  => $t('servers.unknown.desc'),
        'file'  => $t('servers.unknown.file'),
        'code'    => $t('servers.unknown.code', ['path' => $publicPathFwd]),
        'restart' => $t('servers.unknown.restart'),
    ],
];

$accessDefault = 'full';
if ($isHostingPanel || $isDocker || $stackName !== null) {
    $accessDefault = 'panel';
} elseif ($isShared) {
    $accessDefault = 'none';
} elseif ($isCliServer) {
    $accessDefault = 'full';
}

// The page asks for this file itself: a server that hands it out would hand out logs and backups too.
$storageProbeUrl = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/')
    . '/storage/serve-probe.txt';

$jsFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
$autoFixesForJs = array_values(array_map(static fn (array $f): array => [
    'id'          => $f['id'],
    'label'       => $f['label'],
    'desc'        => $f['desc'],
    'available'   => $f['available'],
    'recommended' => $f['recommended'],
    'exists'      => $f['exists'],
    'group'       => $f['group'],
], $autoFixes));

// Panel UI guides for JS
$panelGuidesForJs = [];
foreach (array_keys($panelDisplayNames) as $exportKey) {
    $ui = $exportKey === 'generic'
        ? $panelUi // may be generic already
        : $buildPanelUi($exportKey);
    // always build from key so all panels are selectable
    if ($exportKey !== 'generic') {
        $ui = $buildPanelUi($exportKey);
    } else {
        $ui = [
            'name'       => $t('panel_common.generic_name'),
            'icon'       => 'bolt',
            'hint'       => $t('panel_common.generic_hint', ['path' => $publicPathFwd]),
            'crumbs'     => array_values(array_filter((array) $tRaw('panel_common.generic_crumbs'), 'is_string')),
            'root_label' => $t('panel_common.generic_root'),
            'root_value' => $publicPathFwd,
            'php_label'  => $t('panel_common.generic_php'),
            'php_value'  => $t('panel_common.php_value', ['php' => $reqPhpMin]),
            'ext_label'  => $t('panel_common.generic_ext'),
            'notes'      => array_merge(
                array_values(array_filter((array) $tRaw('panel_common.default_notes'), 'is_string')),
                array_values(array_filter((array) $tRaw('panel_common.generic_notes'), 'is_string'))
            ),
        ];
    }
    $panelGuidesForJs[$exportKey] = [
        'name'       => $ui['name'],
        'icon'       => $ui['icon'],
        'hint'       => $ui['hint'],
        'crumbs'     => $ui['crumbs'],
        'root_label' => $ui['root_label'],
        'root_value' => $ui['root_value'],
        'php_label'  => $ui['php_label'],
        'php_value'  => $ui['php_value'],
        'ext_label'  => $ui['ext_label'],
        'notes'      => $ui['notes'],
    ];
}

// Flat UI bag for JS
$uiForJs = $T['ui'] ?? [];
$langNames = $T['lang']['names'] ?? [];
$langOptions = [];
foreach ($setupLocales as $code) {
    $fileOk = $code === 'en' || is_file($currentPath . '/i18n/' . $code . '/setup_root.php');
    $langOptions[] = [
        'code' => $code,
        'name' => is_string($langNames[$code] ?? null) ? $langNames[$code] : strtoupper($code),
        'flag' => $setupLangFlags[$code] ?? '🌐',
        'full' => $fileOk,
    ];
}
// Full translations first
usort($langOptions, static function (array $a, array $b): int {
    if ($a['full'] !== $b['full']) {
        return $a['full'] ? -1 : 1;
    }

    return strcmp($a['code'], $b['code']);
});

// --- Server catalog for the setup UI -----------------------------------------

$communityUrl = 'https://discord.gg/BcBMeVJJsd';
$supportUrl   = 'https://flute-cms.com';

$letterMark = static fn (string $text, string $color): string =>
    '<span class="srv-mark" style="background:' . $color . '">' . $text . '</span>';

// Official brand marks that have no compact single-path form (inline, no CDN)
$ispmanagerLogo = '<svg width="22" height="22" viewBox="0 0 256 256" aria-hidden="true"><defs><linearGradient id="ispm-g" x1="256" y1="256" x2="0" y2="0" gradientTransform="matrix(1 0 0 -1 0 256)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#749eff"/><stop offset="1" stop-color="#568aff"/></linearGradient></defs><rect width="256" height="256" rx="76.8" ry="76.8" fill="url(#ispm-g)"/><path d="M131.43 76.21H91.87a4.13 4.13 0 00-3.95 2.86L58.7 174.69c-.75 2.55 1.19 5.1 3.95 5.1h39.56a4.13 4.13 0 003.95-2.86l29.28-95.68c.69-2.49-1.25-5.04-4.01-5.04zm61.89 0h-39.56a4.13 4.13 0 00-3.95 2.86l-29.22 95.62c-.75 2.55 1.19 5.1 3.95 5.1h39.56c1.82 0 3.38-1.15 3.95-2.86l29.28-95.68c.69-2.49-1.25-5.04-4.01-5.04z" fill="#fff"/></svg>';

$directadminLogo = '<img width="20" height="20" alt="" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAYAAABzenr0AAACwUlEQVR42sSXy0tVQRzHP7fyQVD0oCF7UOuWswkCiYhoLCShNkUIUUEPqcRH17g3e6hkpVJpWCEVZdBjVVKzadtyltG/0Ei1C030thlhONwz955zvTjLOfOb7/f3/T3ObzKFQoHlXKvSGElta4AHwHejxGglBFakAF8NDAPngSGp7dlKCGSShEBqWws8Bk572zNAm1FioqoKSG3XFQEHqAfGpLbnqh2CXcDRmG91jkRb1QgYJb457/8E7rortb2wZDkgtV0LNAKfjRIFt3cMeAqsjzGbBbqMEo8qUkBqWw88A94DHZ4SH4BTASXqgBGp7aXUCkht1wCjQKvbmgOyRolh70wpJeYd8YeL6pWlgNR2AzDugQPUAPektj0RJVoBG3P3SuC+r165IRgETsSc7ZPadnkkpoAzwHSg0/ZLbduTEPgC/CqR6TmPxCdH4neMTa3rmFeT5MB+4BXQEFAvZ5To92wU8BzYHHO+APQYJQZLVoFR4itwEvgZIHBbapv3bLTLiTibjLPpTtIHdgNvgR0BIkNAt1FiwdnsdeptDygxYJTIldMJ55xBaNUUKb+FUOn7Y0CoETUCH4GdoTAA7Z73+0ooNg/kjRLZ4EDiZHwNbA2A3zJK9Ho2B1wSbgnY3AT6SzWiZuAdsC1wUR9ww7M5BEyWIHwd6It2xWIKtAAikED5SPk1ARPApkAe5aPlF8qBrPsBxcnugx904HG1vwD0xoEXJWCUmHad7U3komsuhovgLS5PGgJqZV1rTz4PuOFzEmhyng943w4DL4GNAc+7jRJDqecBo8Rf998/DtzxwI8ALwLgc+WCp5mKm12pxYH/c3PDyJKP5VLbPcBUYAAB6CzX8zRT8Q9HIM7zy0nB04SgHngSmZZmgStGifGqP82MEjPARTcLLiZcR1rwxApEnmhj7nE6QgUrs9zP8/8DAMxcG56Z/a0mAAAAAElFTkSuQmCC"/>';

$openserverLogo = '<img width="20" height="20" alt="" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAYAAABzenr0AAABJklEQVR42u2XNXbDQBRFsxgzQ5c2uIVwGdpHiJZiWIRFrVRnetVKJXiZF2bOn4D/OddsvStpcGJcC5O5omakiTUQIr7KLFHAOtyeRe94Ff2TNRGYpTMp4lEgvhMuKUGBjAI3H5ZLRQlu8pj9SKDTbn4rrwt0Wuh+Dzz22wWGgwFcxzEjwEu1t7cLVhAEZgRazTo2NtZxFkVQSmF+bkb2FlCi2ahhd3cHrDAM+ZmcANna2gSDlTrF9PSUrMD+/h5Yvu+jXqvylsgJMGgw6MNxbDTqDG/wM/lGyDbQbjWMjAOUeHTWvC3P1BcLPA2vBq8Kb8tdrq8Uhb9XgAEMajXv8Sj88wIf468IjAXGAvJLMvOL0sz0stwzvTEp8QVtNBAiYyazx5vjcwECiOL0E15FAAAAAElFTkSuQmCC"/>';

$panelLogo = static function (string $file, string $fallback) use ($currentPath): string {
    $svg = @file_get_contents($currentPath . '/public/assets/img/installer/panels/' . $file . '.svg');

    return $svg
        ? '<img width="22" height="22" alt="" src="data:image/svg+xml;base64,' . base64_encode($svg) . '">'
        : $fallback;
};

/**
 * kind: panel (hosting UI mock) | vhost (config files) | cli
 * stepsKey → docs.steps.*, guideKey → $guides, panelKey → $panelGuidesForJs
 *
 * @var list<array{key:string,name:string,tag:string,icon:string,kind:string,stepsKey:string,guideKey:?string,panelKey:?string}>
 */
$serverCatalog = [
    ['key' => 'cpanel',      'name' => 'cPanel',       'tag' => $t('docs.tag_shared'),    'icon' => $panelLogo('cpanel', $icon('cpanel', 22)), 'kind' => 'panel', 'stepsKey' => 'cpanel',      'guideKey' => null,      'panelKey' => 'cpanel'],
    ['key' => 'ispmanager',  'name' => 'ISPmanager',   'tag' => $t('docs.tag_shared'),    'icon' => $ispmanagerLogo,               'kind' => 'panel', 'stepsKey' => 'ispmanager',  'guideKey' => null,      'panelKey' => 'ispmanager'],
    ['key' => 'directadmin', 'name' => 'DirectAdmin',  'tag' => $t('docs.tag_shared'),    'icon' => $directadminLogo,              'kind' => 'panel', 'stepsKey' => 'directadmin', 'guideKey' => null,      'panelKey' => 'directadmin'],
    ['key' => 'plesk',       'name' => 'Plesk',        'tag' => $t('docs.tag_shared'),    'icon' => $panelLogo('plesk', $icon('plesk', 22)), 'kind' => 'panel', 'stepsKey' => 'plesk',       'guideKey' => null,      'panelKey' => 'plesk'],
    ['key' => 'apache',      'name' => 'Apache',       'tag' => $t('docs.tag_vhost'),     'icon' => $icon('apache', 20),           'kind' => 'vhost', 'stepsKey' => 'apache',      'guideKey' => 'apache',  'panelKey' => null],
    ['key' => 'nginx',       'name' => 'Nginx',        'tag' => $t('docs.tag_vhost'),     'icon' => $icon('nginx', 18),            'kind' => 'vhost', 'stepsKey' => 'nginx',       'guideKey' => 'nginx',   'panelKey' => null],
    ['key' => 'iis',         'name' => 'IIS',          'tag' => $t('docs.tag_windows'),   'icon' => $icon('windows', 16),          'kind' => 'vhost', 'stepsKey' => 'iis',         'guideKey' => 'iis',     'panelKey' => null],
    ['key' => 'laragon',     'name' => 'Laragon',      'tag' => $t('docs.tag_local'),     'icon' => $icon('laragon', 20),          'kind' => 'vhost', 'stepsKey' => 'laragon',     'guideKey' => 'apache',  'panelKey' => null],
    ['key' => 'openserver',  'name' => 'OpenServer',   'tag' => $t('docs.tag_local'),     'icon' => $openserverLogo,               'kind' => 'vhost', 'stepsKey' => 'openserver',  'guideKey' => 'apache',  'panelKey' => null],
    ['key' => 'docker',      'name' => 'Docker',       'tag' => $t('docs.tag_container'), 'icon' => $icon('docker', 20),           'kind' => 'vhost', 'stepsKey' => 'docker',      'guideKey' => 'nginx',   'panelKey' => null],
    ['key' => 'xampp',       'name' => 'XAMPP',        'tag' => $t('docs.tag_local'),     'icon' => $icon('xampp', 20),            'kind' => 'vhost', 'stepsKey' => 'xampp',       'guideKey' => 'apache',  'panelKey' => null],
    ['key' => 'php',         'name' => 'PHP built-in', 'tag' => $t('docs.tag_local'),     'icon' => $icon('php', 22),              'kind' => 'cli',   'stepsKey' => 'php',         'guideKey' => 'php',     'panelKey' => null],
    ['key' => 'generic',     'name' => $t('servers.unknown.label'), 'tag' => $t('servers.unknown.desc'), 'icon' => $icon('bolt', 18), 'kind' => 'panel', 'stepsKey' => 'generic', 'guideKey' => 'unknown', 'panelKey' => 'generic'],
];

$catalogKeys = array_column($serverCatalog, 'key');

if ($panelKey !== null && ! in_array($panelKey, $catalogKeys, true)) {
    array_unshift($serverCatalog, [
        'key'      => $panelKey,
        'name'     => $panelDisplayNames[$panelKey] ?? $panelKey,
        'tag'      => $t('docs.tag_shared'),
        'icon'     => $panelLogo(
            ['fastpanel' => 'fast', 'hestia' => 'hestia'][$panelKey] ?? '',
            $letterMark(strtoupper(substr($panelKey, 0, 2)), '#334155'),
        ),
        'kind'     => 'panel',
        'stepsKey' => isset($T['docs']['steps'][$panelKey]) ? $panelKey : 'generic',
        'guideKey' => null,
        'panelKey' => $panelKey,
    ]);
    $catalogKeys[] = $panelKey;
}

if ($panelKey === null && in_array($serverType, ['caddy', 'litespeed'], true)) {
    array_unshift($serverCatalog, [
        'key'      => $serverType,
        'name'     => $guides[$serverType]['label'],
        'tag'      => $t('docs.tag_vhost'),
        'icon'     => $icon($serverType === 'caddy' ? 'caddy' : 'bolt', 18),
        'kind'     => 'vhost',
        'stepsKey' => $serverType === 'caddy' ? 'nginx' : 'apache',
        'guideKey' => $serverType,
        'panelKey' => null,
    ]);
    $catalogKeys[] = $serverType;
}

$detectedCatalogKey = 'generic';
if ($panelKey !== null && in_array($panelKey, $catalogKeys, true)) {
    $detectedCatalogKey = $panelKey;
} elseif ($isDocker) {
    $detectedCatalogKey = 'docker';
} elseif ($stackName === 'Open Server Panel') {
    $detectedCatalogKey = 'openserver';
} elseif ($stackName === 'Laragon') {
    $detectedCatalogKey = 'laragon';
} elseif ($stackName === 'XAMPP') {
    $detectedCatalogKey = 'xampp';
} elseif (in_array($serverType, $catalogKeys, true)) {
    $detectedCatalogKey = $serverType;
}

$serverCatalogForJs = array_map(static fn (array $s): array => [
    'key'      => $s['key'],
    'name'     => $s['name'],
    'tag'      => $s['tag'],
    'kind'     => $s['kind'],
    'stepsKey' => $s['stepsKey'],
    'guideKey' => $s['guideKey'],
    'panelKey' => $s['panelKey'],
], $serverCatalog);

$docsForJs = $T['docs'] ?? [];

// Real Flute logo, inlined (public/ is not the web root while this page shows)
$fluteLogoSvg = @file_get_contents(__DIR__ . '/public/assets/img/logo.svg') ?: '';
$fluteLogoSvg = preg_replace('/\s(?:width|height)="\d+"/', '', $fluteLogoSvg, 2);

define('FLUTE_SETUP_ROOT', true);
require __DIR__ . '/setup/view.php';
