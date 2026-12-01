<?php

declare(strict_types = 1);

/**
 * The shared look of the pages shown before the application can render anything.
 *
 * Fully inline and free of file reads: the crash page is built in a shutdown handler, memory exhaustion included.
 *
 * @param string $body trusted HTML
 */
function flute_service_page(string $title, string $body, bool $brand = false): string
{
    $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $brandMark = $brand ? '<span class="brand">' . FLUTE_SERVICE_LOGO . 'Flute</span>' : '';
    $styles = FLUTE_SERVICE_STYLES;
    $lang = flute_service_lang();

    return <<<HTML
        <!DOCTYPE html>
        <html lang="{$lang}">
        <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex">
        <title>{$title}</title>
        <style>{$styles}</style>
        </head>
        <body>
        {$brandMark}
        <main class="col">
        {$body}
        </main>
        </body>
        </html>
        HTML;
}

function flute_service_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/** Escaped text that may wrap after a slash or a namespace separator instead of mid-word. */
function flute_service_breakable(string $value): string
{
    return str_replace(['/', '\\'], ['/<wbr>', '\\<wbr>'], flute_service_escape($value));
}

/**
 * @param list<string> $items trusted HTML, one per step
 */
function flute_service_steps(string $heading, array $items): string
{
    return '<h2>' . $heading . '</h2><ol class="steps"><li>' . implode('</li><li>', $items) . '</li></ol>';
}

/** The four steps of putting vendor/ in place by hand, shared by the two pages that offer it. */
function flute_service_manual_steps(string $heading, string $releasesUrl): string
{
    $link = '<a href="' . flute_service_escape($releasesUrl) . '" target="_blank" rel="noopener">GitHub Releases</a>';

    return flute_service_steps($heading, [
        '<span>' . flute_service_text('manual_open', ['link' => $link]) . '</span>',
        '<span>' . flute_service_text('manual_download') . '</span>',
        '<span>' . flute_service_text('manual_upload') . '</span>',
        '<span>' . flute_service_text('manual_reload') . '</span>',
    ]);
}

/** The language the site chose for this request, once the application is up: a crash after boot speaks it. */
function flute_service_site_lang(): ?string
{
    if (!class_exists(\Flute\Core\App::class, false)) {
        return null;
    }

    try {
        return \Flute\Core\App::getInstance()->getLang();
    } catch (\Throwable) {
        return null;
    }
}

/**
 * The language of a service page, chosen the way the site chooses it: `?lang`, the site's cookie, the site's language, then the browser.
 */
function flute_service_lang(): string
{
    $known = array_keys(FLUTE_SERVICE_TEXTS);

    foreach ([$_GET['lang'] ?? null, $_COOKIE['current_lang'] ?? null, flute_service_site_lang()] as $picked) {
        if (is_string($picked) && in_array($picked, $known, true)) {
            return $picked;
        }
    }

    foreach (explode(',', strtolower((string) ( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' ))) as $tag) {
        $code = substr(trim($tag), 0, 2);
        if (in_array($code, $known, true)) {
            return $code;
        }
    }

    return 'en';
}

/**
 * @param array<string, string|int> $vars replaces `:name` in the text
 */
function flute_service_text(string $key, array $vars = []): string
{
    $text = FLUTE_SERVICE_TEXTS[flute_service_lang()][$key] ?? FLUTE_SERVICE_TEXTS['en'][$key] ?? $key;

    foreach ($vars as $name => $value) {
        $text = str_replace(':' . $name, (string) $value, $text);
    }

    return $text;
}

// Kept in this file, not in i18n/: the crash page reads nothing from disk.
const FLUTE_SERVICE_TEXTS = [
    'en' => [
        'fatal_title' => 'Error :code',
        'fatal_h1' => 'Something went wrong',
        'fatal_lead' => "The error is on the site's side. Try again in a minute.",
        'retry' => 'Try again',
        'home' => 'Home',
        'maint_h1' => 'The site is being updated',
        'maint_lead' => 'This usually takes a few minutes. The page opens by itself when the update is done.',
        'maint_state' => 'Updating',
        'maint_done' => 'Done, opening the site',
        'deps_title' => 'Dependencies are missing',
        'deps_h1' => 'Dependencies are missing or broken',
        'deps_lead' => 'Flute cannot start until the <code>vendor</code> folder is back in order.',
        'ssh_h' => 'With SSH',
        'ssh_folder' => 'Open the project folder:',
        'ssh_install' => 'Install the packages:',
        'ssh_clean' => 'If that fails, start clean:',
        'manual_h' => 'Without SSH',
        'manual_open' => 'Open :link',
        'manual_download' => 'Download the archive with <code>vendor</code> for your version',
        'manual_upload' => 'Upload the <code>vendor</code> folder to the site root',
        'manual_reload' => 'Reload this page',
        'details' => 'Error details',
        'check_again' => 'Check again',
        'deps_hint' => 'Still failing? Check that the web server can read the project files.',
        'vendor_h1' => 'Installing dependencies',
        'vendor_lead' => 'The <code>vendor</code> folder is missing, so Flute is downloading it. This usually takes a minute. Keep the page open.',
        'vendor_starting' => 'Starting…',
        'vendor_manual_h' => 'Install it manually',
        'vendor_blocked_h' => 'Automatic install is unavailable',
        'vendor_stopped_h1' => 'The install stopped',
        'vendor_stopped_lead' => 'Fix the cause and try again, or put the folder in place by hand.',
        'vendor_failed' => 'Installation failed.',
        'vendor_ready' => 'Ready, reloading…',
        'p_resolve' => 'Looking up the release…',
        'p_download' => 'Downloading',
        'p_verify' => 'Verifying the archive…',
        'p_extract' => 'Extracting :done / :total files',
        'p_swap' => 'Installing…',
        'p_cleanup' => 'Cleaning up…',
        'p_done' => 'Ready',
        'p_installed' => 'Dependencies are installed.',
        'p_restarting' => 'Restarting…',
        'req_zip' => 'PHP extension "zip" (ZipArchive) is not available.',
        'req_http' => 'Neither the cURL extension nor allow_url_fopen is available.',
        'req_root' => 'The project root is not writable.',
        'req_storage' => 'storage/app is not writable.',
    ],
    'ru' => [
        'fatal_title' => 'Ошибка :code',
        'fatal_h1' => 'Что-то пошло не так',
        'fatal_lead' => 'Ошибка на стороне сайта. Попробуйте ещё раз через минуту.',
        'retry' => 'Попробовать снова',
        'home' => 'На главную',
        'maint_h1' => 'Сайт обновляется',
        'maint_lead' => 'Обычно это занимает несколько минут. Страница откроется сама, когда обновление закончится.',
        'maint_state' => 'Идёт обновление',
        'maint_done' => 'Готово, открываю сайт',
        'deps_title' => 'Нет зависимостей',
        'deps_h1' => 'Зависимости не установлены или повреждены',
        'deps_lead' => 'Flute не запустится, пока не восстановлена папка <code>vendor</code>.',
        'ssh_h' => 'Через SSH',
        'ssh_folder' => 'Откройте папку проекта:',
        'ssh_install' => 'Установите пакеты:',
        'ssh_clean' => 'Если не помогло, установите заново:',
        'manual_h' => 'Без SSH',
        'manual_open' => 'Откройте :link',
        'manual_download' => 'Скачайте архив с <code>vendor</code> для своей версии',
        'manual_upload' => 'Загрузите папку <code>vendor</code> в корень сайта',
        'manual_reload' => 'Обновите эту страницу',
        'details' => 'Подробности ошибки',
        'check_again' => 'Проверить снова',
        'deps_hint' => 'Не помогло? Проверьте, что веб-сервер может читать файлы проекта.',
        'vendor_h1' => 'Установка зависимостей',
        'vendor_lead' => 'Папки <code>vendor</code> нет, поэтому Flute скачивает её. Обычно это занимает около минуты. Не закрывайте страницу.',
        'vendor_starting' => 'Запуск…',
        'vendor_manual_h' => 'Установить вручную',
        'vendor_blocked_h' => 'Автоматическая установка недоступна',
        'vendor_stopped_h1' => 'Установка остановилась',
        'vendor_stopped_lead' => 'Устраните причину и попробуйте снова или положите папку вручную.',
        'vendor_failed' => 'Установка не удалась.',
        'vendor_ready' => 'Готово, перезагружаю…',
        'p_resolve' => 'Поиск релиза…',
        'p_download' => 'Скачивание',
        'p_verify' => 'Проверка архива…',
        'p_extract' => 'Распаковка: :done из :total файлов',
        'p_swap' => 'Установка…',
        'p_cleanup' => 'Очистка…',
        'p_done' => 'Готово',
        'p_installed' => 'Зависимости установлены.',
        'p_restarting' => 'Перезапуск…',
        'req_zip' => 'Нет расширения PHP «zip» (ZipArchive).',
        'req_http' => 'Недоступны ни расширение cURL, ни allow_url_fopen.',
        'req_root' => 'Нет прав на запись в корень проекта.',
        'req_storage' => 'Нет прав на запись в storage/app.',
    ],
    'uk' => [
        'fatal_title' => 'Помилка :code',
        'fatal_h1' => 'Щось пішло не так',
        'fatal_lead' => 'Помилка на боці сайту. Спробуйте ще раз за хвилину.',
        'retry' => 'Спробувати знову',
        'home' => 'На головну',
        'maint_h1' => 'Сайт оновлюється',
        'maint_lead' => 'Зазвичай це триває кілька хвилин. Сторінка відкриється сама, коли оновлення завершиться.',
        'maint_state' => 'Триває оновлення',
        'maint_done' => 'Готово, відкриваю сайт',
        'deps_title' => 'Немає залежностей',
        'deps_h1' => 'Залежності не встановлені або пошкоджені',
        'deps_lead' => 'Flute не запуститься, доки не відновлено папку <code>vendor</code>.',
        'ssh_h' => 'Через SSH',
        'ssh_folder' => 'Відкрийте папку проєкту:',
        'ssh_install' => 'Встановіть пакети:',
        'ssh_clean' => 'Якщо не допомогло, встановіть заново:',
        'manual_h' => 'Без SSH',
        'manual_open' => 'Відкрийте :link',
        'manual_download' => 'Завантажте архів із <code>vendor</code> для своєї версії',
        'manual_upload' => 'Завантажте папку <code>vendor</code> у корінь сайту',
        'manual_reload' => 'Оновіть цю сторінку',
        'details' => 'Подробиці помилки',
        'check_again' => 'Перевірити знову',
        'deps_hint' => 'Не допомогло? Перевірте, що вебсервер може читати файли проєкту.',
        'vendor_h1' => 'Встановлення залежностей',
        'vendor_lead' => 'Папки <code>vendor</code> немає, тому Flute завантажує її. Зазвичай це триває близько хвилини. Не закривайте сторінку.',
        'vendor_starting' => 'Запуск…',
        'vendor_manual_h' => 'Встановити вручну',
        'vendor_blocked_h' => 'Автоматичне встановлення недоступне',
        'vendor_stopped_h1' => 'Встановлення зупинилося',
        'vendor_stopped_lead' => 'Усуньте причину і спробуйте знову або покладіть папку вручну.',
        'vendor_failed' => 'Встановлення не вдалося.',
        'vendor_ready' => 'Готово, перезавантажую…',
        'p_resolve' => 'Пошук релізу…',
        'p_download' => 'Завантаження',
        'p_verify' => 'Перевірка архіву…',
        'p_extract' => 'Розпакування: :done із :total файлів',
        'p_swap' => 'Встановлення…',
        'p_cleanup' => 'Очищення…',
        'p_done' => 'Готово',
        'p_installed' => 'Залежності встановлено.',
        'p_restarting' => 'Перезапуск…',
        'req_zip' => 'Немає розширення PHP «zip» (ZipArchive).',
        'req_http' => 'Недоступні ні розширення cURL, ні allow_url_fopen.',
        'req_root' => 'Немає прав на запис у корінь проєкту.',
        'req_storage' => 'Немає прав на запис у storage/app.',
    ],
];

// A copy of public/assets/img/logo.svg with the grey part following the text colour.
const FLUTE_SERVICE_LOGO = '<svg aria-hidden="true" viewBox="0 0 1991 2373" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M539.846 1621.96C537.789 2054.34 536.247 2145.86 530.077 2152.54C526.478 2157.68 520.309 2161.28 517.224 2161.28C514.139 2161.28 486.376 2145.34 455.014 2125.81C424.167 2106.78 336.251 2052.28 259.645 2004.98C175.328 1952.54 110.034 1908.33 93.0676 1892.39C55.022 1855.89 27.7732 1812.19 12.8634 1764.37L0.0101389 1723.76V1236.88C0.0101389 698.069 -1.5322 724.804 33.4286 651.797C56.0503 605.011 105.921 551.028 157.848 517.609C179.956 503.214 325.454 410.671 480.721 311.958C985.082 -8.34471 942.409 16.8476 1003.59 3.99439C1045.75 -4.7458 1090.99 0.909699 1135.72 20.4466C1172.22 36.8987 1534.17 262.601 1553.19 281.11C1571.19 298.59 1572.22 313.5 1556.28 331.495C1550.11 339.207 1476.59 388.049 1393.3 439.976C1310.01 491.903 1113.1 615.294 956.291 714.521C639.073 914.003 616.451 931.483 579.434 1002.43C540.36 1077.5 542.931 1039.45 539.846 1621.96Z" fill="currentColor"/><path d="M1144.74 1439.24C1054.26 1496.83 970.967 1548.75 959.656 1554.41C928.809 1570.35 884.089 1570.84 848.605 1555.95C794.631 1533.31 760.174 1499.91 733.953 1444.9C727.864 1432.12 719.632 1411.61 719.632 1411.61L718.016 1308.14C718.016 1209.94 718.53 1203.77 731.383 1170.87C766.344 1080.38 811.073 1032.05 928.809 958.019C974.052 929.742 1167.88 806.351 1359.65 683.989C1749.36 435.664 1742.16 439.263 1800.77 454.687C1893.31 478.337 1965.81 551.857 1985.34 642.858C1995.11 686.045 1989.46 780.645 1975.58 822.289C1950.9 894.782 1896.91 964.189 1833.68 1004.81L1833.66 1004.81C1816.68 1015.62 1754.48 1055.2 1694.86 1092.21C1500.01 1214.57 1311.83 1333.33 1144.74 1439.24Z" fill="url(#paint0_linear_1961_548)"/><path d="M1258.08 2194.01C1114.13 2285.01 985.596 2363.16 973.257 2366.76C911.047 2386.3 833.414 2359.05 775.831 2297.87C731.616 2250.05 710.537 2194.01 710.537 2119.98C710.537 2043.89 734.187 1976.02 782.515 1915.87C815.934 1873.71 833.414 1859.83 918.759 1805.84C958.347 1781.17 1010.27 1747.75 1034.44 1732.32C1058.6 1716.39 1102.3 1688.62 1132.12 1669.6C1270.94 1581.68 1405.64 1495.82 1499.73 1435.67C1656.02 1335.93 1759.87 1270.64 1779.41 1260.87C1788.67 1256.24 1808.72 1251.1 1823.63 1249.56C1877.61 1243.9 1939.82 1286.06 1968.61 1348.27C1982.49 1378.09 1983.01 1382.2 1984.55 1476.8C1986.61 1595.57 1980.95 1630.53 1946.5 1699.93C1917.71 1758.03 1870.93 1807.9 1810.77 1844.92C1767.59 1871.65 1640.08 1951.86 1258.08 2194.01Z" fill="url(#paint1_linear_1961_548)"/><defs><linearGradient id="paint0_linear_1961_548" x1="1918.45" y1="560.948" x2="826.466" y2="1406.11" gradientUnits="userSpaceOnUse"><stop stop-color="#FB691E"/><stop offset="1" stop-color="#FEA805"/></linearGradient><linearGradient id="paint1_linear_1961_548" x1="411.364" y1="2550.45" x2="1982.02" y2="1600.58" gradientUnits="userSpaceOnUse"><stop stop-color="#E93424"/><stop offset="1" stop-color="#FE701D"/></linearGradient></defs></svg>';

const FLUTE_SERVICE_STYLES = <<<'CSS'
    @font-face { font-family: Onest; font-weight: 300 800; font-display: swap; src: url(/assets/fonts/onest/Onest-latin.woff2) format('woff2'); unicode-range: U+0000-00FF, U+2000-206F; }
    @font-face { font-family: Onest; font-weight: 300 800; font-display: swap; src: url(/assets/fonts/onest/Onest-cyrillic.woff2) format('woff2'); unicode-range: U+0301, U+0400-045F, U+0490-0491, U+2116; }
    :root {
        --bg: #f4f4f5; --stage: #e9e9ec; --panel: #fff; --fill: rgba(20, 20, 24, .05); --fill-2: rgba(20, 20, 24, .09);
        --text: #16171a; --muted: #686b73; --faint: #d3d3d8; --accent: #e04e0b; --on-accent: #fff; --ok: #17914c; --bad: #d92d20;
        --mono: ui-monospace, 'SF Mono', Menlo, Consolas, monospace; color-scheme: light;
    }
    @media (prefers-color-scheme: dark) {
        :root {
            --bg: #0c0c0d; --stage: #141416; --panel: #1b1b1e; --fill: rgba(255, 255, 255, .06); --fill-2: rgba(255, 255, 255, .1);
            --text: #f1f2f3; --muted: #979aa1; --faint: #2c2c31; --accent: #fb691e; --ok: #4ade80; --bad: #f97066; color-scheme: dark;
        }
    }
    * { box-sizing: border-box; }
    html, body { min-height: 100%; }
    body {
        margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 96px 20px 64px;
        background: var(--bg) linear-gradient(to bottom, color-mix(in oklab, var(--accent) 5%, var(--bg)), var(--bg) 320px) no-repeat;
        color: var(--text); font: 15px/1.5 Onest, system-ui, -apple-system, 'Segoe UI', sans-serif;
        -webkit-font-smoothing: antialiased;
    }
    p, h1, h2, ol, ul, pre { margin: 0; }
    ol, ul { padding: 0; list-style: none; }
    a { color: inherit; }
    [hidden] { display: none !important; }
    :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
    .brand { position: absolute; left: 28px; top: 28px; display: inline-flex; align-items: center; gap: 10px; font-size: 22px; font-weight: 700; letter-spacing: -.03em; }
    .brand svg { width: 30px; height: auto; }
    .col { width: 100%; max-width: 520px; text-align: center; }
    .numeral { margin-bottom: 4px; font-size: 128px; line-height: 1; font-weight: 700; letter-spacing: -.05em; color: var(--faint); }
    h1 { font-size: 30px; line-height: 1.2; font-weight: 600; letter-spacing: -.02em; text-wrap: balance; }
    h2 { margin-bottom: 14px; font-size: 15px; font-weight: 600; }
    .lead { margin: 10px auto 0; max-width: 44ch; color: var(--muted); text-wrap: pretty; }
    code { padding: 2px 6px; border-radius: 6px; background: var(--fill-2); font: 13px/1.5 var(--mono); overflow-wrap: anywhere; -webkit-box-decoration-break: clone; box-decoration-break: clone; }
    .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 28px; }
    .btn {
        display: inline-flex; align-items: center; justify-content: center; height: 44px; padding: 0 20px; border: 0; border-radius: 12px;
        background: var(--accent); color: var(--on-accent); font: inherit; font-weight: 600; text-decoration: none; cursor: pointer;
        transition: background .15s, transform .1s;
    }
    .btn:active { transform: scale(.98); }
    .btn--quiet { background: var(--fill); color: var(--text); font-weight: 500; }
    .btn--quiet:hover { background: var(--fill-2); }
    .bar { height: 6px; margin-top: 32px; border-radius: 3px; background: var(--fill-2); overflow: hidden; }
    .bar i { display: block; width: 0; height: 100%; border-radius: 3px; background: var(--accent); transition: width .4s ease-out; }
    .bar--wait i { width: 36%; animation: wait 1.4s ease-in-out infinite alternate; }
    @keyframes wait { from { transform: translateX(-30%); } to { transform: translateX(208%); } }
    .status { display: flex; justify-content: space-between; gap: 16px; margin-top: 12px; font-size: 13px; color: var(--muted); font-variant-numeric: tabular-nums; }
    .panel { margin-top: 28px; padding: 24px; border-radius: 20px; background: var(--stage); text-align: left; }
    .panel + .panel { margin-top: 12px; }
    .panel > * + h2 { margin-top: 24px; }
    .steps { display: grid; gap: 12px; counter-reset: step; }
    .steps li { display: grid; grid-template-columns: 24px minmax(0, 1fr); gap: 12px; counter-increment: step; }
    .steps li::before {
        content: counter(step); width: 24px; height: 24px; display: grid; place-items: center; border-radius: 50%; background: var(--fill-2);
        font-size: 12px; font-weight: 600;
    }
    .steps a { text-underline-offset: 3px; }
    .steps .cmd { display: block; margin-top: 6px; padding: 8px 10px; border-radius: 8px; }
    .list { display: grid; gap: 6px; padding-left: 18px; list-style: disc; color: var(--muted); }
    .notice { display: flex; gap: 10px; margin-top: 20px; padding: 12px 14px; border-radius: 12px; background: var(--fill); font-size: 14px; text-align: left; overflow-wrap: anywhere; }
    .notice::before { content: ''; flex: none; width: 18px; height: 18px; margin-top: 1px; background: var(--bad); -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='1.7' stroke-linecap='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='M12 8v4.5M12 16h.01'/%3E%3C/svg%3E") center / contain no-repeat; mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='1.7' stroke-linecap='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='M12 8v4.5M12 16h.01'/%3E%3C/svg%3E") center / contain no-repeat; }
    .trace { margin-top: 20px; padding: 14px 16px; border-radius: 12px; background: var(--panel); font: 13px/1.6 var(--mono); text-align: left; white-space: pre-wrap; overflow-wrap: break-word; }
    .hint { margin-top: 16px; font-size: 13px; color: var(--muted); }
    .more { margin-top: 20px; text-align: left; }
    .more summary { display: inline-block; color: var(--muted); font-size: 13.5px; cursor: pointer; list-style: none; }
    .more summary::-webkit-details-marker { display: none; }
    .more summary::before { content: '›'; display: inline-block; margin-right: 8px; transition: transform .2s; }
    .more[open] summary::before { transform: rotate(90deg); }
    .more summary:hover, .more[open] summary { color: var(--text); }
    .more .trace { margin-top: 12px; }
    @media (max-width: 599px) {
        body { padding: 88px 20px 40px; }
        .brand { left: 20px; top: 20px; }
        .numeral { font-size: 96px; }
        h1 { font-size: 26px; }
        .actions .btn { flex: 1 1 auto; }
        .panel { padding: 20px; }
    }
    @media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }
    CSS;
