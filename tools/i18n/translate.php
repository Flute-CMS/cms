<?php

declare(strict_types = 1);

/*
 * Fills the language files of every locale from the English ones with the dev AI provider (config-dev/ai.php `byok`).
 * Only keys a locale lacks are sent; a translation that loses a placeholder or a tag is dropped and the key keeps
 * falling back to English. Safe to stop and run again.
 *
 * php tools/i18n/translate.php [--locales=de,fr] [--only=i18n,app/Modules/YourModule] [--model=id] [--concurrency=6] [--dry-run]
 */

require __DIR__ . '/markup.php';

const LANGUAGES = [
    'bg' => 'Bulgarian',
    'br' => 'Brazilian Portuguese',
    'cs' => 'Czech',
    'de' => 'German',
    'es' => 'Spanish',
    'fr' => 'French',
    'ja' => 'Japanese',
    'pl' => 'Polish',
    'pt' => 'European Portuguese',
    'ru' => 'Russian',
    'sv' => 'Swedish',
    'uk' => 'Ukrainian',
    'uz' => 'Uzbek (Latin script)',
    'zh' => 'Simplified Chinese',
];

const BATCH_KEYS = 60;

const BATCH_BYTES = 6000;

$root = dirname(__DIR__, 2);
$options = getopt('', ['locales:', 'only:', 'model:', 'concurrency:', 'dry-run']);
$locales = isset($options['locales']) ? explode(',', (string) $options['locales']) : array_keys(LANGUAGES);
$only = isset($options['only']) ? explode(',', (string) $options['only']) : [];
$concurrency = max(1, (int) ( $options['concurrency'] ?? 6 ));
$dryRun = isset($options['dry-run']);

foreach ($locales as $locale) {
    if (!isset(LANGUAGES[$locale])) {
        fwrite(STDERR, "unknown locale {$locale}\n");
        exit(2);
    }
}

$provider = ( require $root . '/config-dev/ai.php' )['byok'] ?? null;
if (!is_array($provider) || ( $provider['api_key'] ?? '' ) === '') {
    fwrite(STDERR, "config-dev/ai.php has no byok provider\n");
    exit(2);
}

if (isset($options['model'])) {
    $provider['model'] = (string) $options['model'];
}

$jobs = [];
foreach (langDirectories($root, $only) as $dir) {
    foreach (glob($dir . '/en/*.php') ?: [] as $source) {
        $english = flatten(loadArray($source));
        foreach ($locales as $locale) {
            $target = $dir . '/' . $locale . '/' . basename($source);
            $missing = array_diff_key($english, flatten(is_file($target) ? loadArray($target) : []));
            // An empty English value means "use the default": nothing to translate, written as is.
            $empty = array_filter($missing, static fn(mixed $value): bool => $value === '');
            if ($empty !== [] && !$dryRun) {
                writeLocale($source, $target, $empty);
            }
            $missing = array_diff_key($missing, $empty);
            if ($missing !== []) {
                $jobs[] = ['source' => $source, 'target' => $target, 'locale' => $locale, 'missing' => $missing];
            }
        }
    }
}

$keys = array_sum(array_map(static fn(array $job): int => count($job['missing']), $jobs));
echo count($jobs), " files to fill, {$keys} keys\n";
if ($dryRun) {
    exit(0);
}

$queue = [];
foreach ($jobs as $jobIndex => $job) {
    foreach (batches($job['missing']) as $batch) {
        $queue[] = ['job' => $jobIndex, 'batch' => $batch, 'attempt' => 0];
    }
    $jobs[$jobIndex]['left'] = count(batches($job['missing']));
    $jobs[$jobIndex]['translated'] = [];
}

$done = 0;
$dropped = 0;
$finished = 0;
$multi = curl_multi_init();
$inFlight = [];
$limit = $concurrency;
$pauseUntil = 0;
$streak = 0;

while ($queue !== [] || $inFlight !== []) {
    while ($queue !== [] && count($inFlight) < $limit && time() >= $pauseUntil) {
        $item = array_shift($queue);
        $job = $jobs[$item['job']];
        $handle = request($provider, $item['batch'], $job['locale'], domainOf($root, $job['source']));
        curl_multi_add_handle($multi, $handle);
        $inFlight[spl_object_id($handle)] = [$handle, $item];
    }

    if ($inFlight === []) {
        usleep(500_000);
        continue;
    }

    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 1.0);

    while (( $info = curl_multi_info_read($multi) ) !== false) {
        $handle = $info['handle'];
        [, $item] = $inFlight[spl_object_id($handle)];
        unset($inFlight[spl_object_id($handle)]);
        $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $answer = $code === 200 ? parseAnswer((string) curl_multi_getcontent($handle), $item['batch']) : null;
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);

        if ($code === 429) {
            $limit = max(1, intdiv($limit, 2));
            $pauseUntil = time() + 20;
            $streak = 0;
            fwrite(STDERR, "  rate limited, {$limit} at a time\n");
            $queue[] = $item;
            continue;
        }

        if ($answer === null && $item['attempt'] < 3) {
            fwrite(STDERR, "  HTTP {$code}, retrying a batch of " . count($item['batch']) . "\n");
            $item['attempt']++;
            $queue[] = $item;
            continue;
        }

        if ($answer !== null && ++$streak >= 10 && $limit < $concurrency) {
            $limit++;
            $streak = 0;
        }

        $jobIndex = $item['job'];
        foreach ($item['batch'] as $key => $english) {
            $value = $answer[$key] ?? null;
            if (is_string($value) && $value !== '' && keepsMarkup($english, $value)) {
                $jobs[$jobIndex]['translated'][$key] = $value;
                continue;
            }
            $dropped++;
            $lost = is_string($value) && $value !== ''
                ? implode(' ', array_diff(markupTokens($english), markupTokens($value)))
                . ' / '
                . implode(' ', array_diff(markupTokens($value), markupTokens($english)))
                : 'no answer';
            fwrite(STDERR, "  dropped {$jobs[$jobIndex]['locale']} {$key}: {$lost}\n");
        }

        if (--$jobs[$jobIndex]['left'] === 0) {
            $job = $jobs[$jobIndex];
            if ($job['translated'] !== []) {
                writeLocale($job['source'], $job['target'], $job['translated']);
            }
            $done += count($job['translated']);
            $finished++;
            printf(
                "[%d/%d] %s: %d/%d\n",
                $finished,
                count($jobs),
                substr($job['target'], strlen($root) + 1),
                count($job['translated']),
                count($job['missing']),
            );
            unset($jobs[$jobIndex]['translated']);
        }
    }
}

curl_multi_close($multi);

echo "translated {$done}, dropped {$dropped}\n";

/** @return list<string> */
function langDirectories(string $root, array $only): array
{
    $patterns = [
        $root . '/i18n',
        $root . '/app/Core/Modules/*/Packages/*/Resources/lang',
        $root . '/app/Core/Modules/*/Resources/lang',
        $root . '/app/Core/Modules/*/lang',
        $root . '/app/Modules/*/Resources/lang',
        $root . '/app/Modules/*/*/*/Resources/lang',
        $root . '/app/Modules/*/*/Resources/lang',
        $root . '/app/Modules/*/lang',
        $root . '/app/Themes/*/lang',
    ];
    $dirs = [];
    foreach ($patterns as $pattern) {
        foreach (glob($pattern, GLOB_ONLYDIR) ?: [] as $dir) {
            $relative = substr($dir, strlen($root) + 1);
            if (!is_dir($dir . '/en')) {
                continue;
            }
            if ($only !== [] && !array_filter($only, static fn(string $p): bool => str_starts_with($relative, $p))) {
                continue;
            }
            $dirs[$dir] = $dir;
        }
    }

    return array_values($dirs);
}

function loadArray(string $file): array
{
    $data = include $file;

    return is_array($data) ? $data : [];
}

/** @return array<string, string> path joined by "\0" => text */
function flatten(array $data, string $prefix = ''): array
{
    $out = [];
    foreach ($data as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix . "\0" . $key;
        if (is_array($value)) {
            $out += flatten($value, $path);
        } elseif (is_string($value)) {
            $out[$path] = $value;
        }
    }

    return $out;
}

/** @return list<array<string, string>> */
function batches(array $missing): array
{
    $batches = [];
    $current = [];
    $bytes = 0;
    foreach ($missing as $key => $text) {
        if ($current !== [] && ( count($current) >= BATCH_KEYS || ( $bytes + strlen($text) ) > BATCH_BYTES )) {
            $batches[] = $current;
            $current = [];
            $bytes = 0;
        }
        $current[$key] = $text;
        $bytes += strlen($text);
    }
    if ($current !== []) {
        $batches[] = $current;
    }

    return $batches;
}

function domainOf(string $root, string $source): string
{
    return substr(dirname($source, 2), strlen($root) + 1) . ' / ' . basename($source, '.php');
}

/** @param array<string, string> $batch */
function request(array $provider, array $batch, string $locale, string $domain): CurlHandle
{
    $ids = [];
    foreach (array_keys($batch) as $n => $key) {
        $ids['k' . $n] = $batch[$key];
    }

    $prompt =
        'Translate the values of this JSON object from English to '
        . LANGUAGES[$locale]
        . '. They are interface '
        . 'strings of Flute CMS, a website engine for game server communities (file: '
        . $domain
        . '). Rules: return '
        . 'only a JSON object with exactly the same keys; keep every placeholder such as :name, {name}, %count%, %s '
        . 'and every HTML tag and entity exactly as written; in a {{button:Label|link}} block translate only Label; '
        . 'keep product, game and brand names (Flute, Discord, Steam, Telegram, Minecraft, CS2) as they are; keep Markdown, line breaks and URLs; when a value is plural forms '
        . 'separated by |, give the forms '
        . LANGUAGES[$locale]
        . ' needs in the same | format; otherwise keep the '
        . 'number of | parts; localize date and number format patterns; write short, natural interface language, '
        . 'not a word-for-word copy; address the user the way modern apps in that language do.';

    $handle = curl_init(rtrim((string) $provider['base_url'], '/') . '/chat/completions');
    $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $provider['api_key']];
    foreach ((array) ( $provider['headers'] ?? [] ) as $name => $value) {
        $headers[] = $name . ': ' . $value;
    }
    if (( $provider['session_header'] ?? '' ) !== '') {
        $headers[] = $provider['session_header'] . ': flute-i18n-' . $locale;
    }

    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 240,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode([
            'model' => $provider['model'],
            'temperature' => 0.2,
            'thinking' => ['type' => 'disabled'],
            'messages' => [
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => json_encode($ids, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
        ], JSON_UNESCAPED_UNICODE),
    ]);

    return $handle;
}

/**
 * @param array<string, string> $batch
 *
 * @return array<string, string>|null
 */
function parseAnswer(string $body, array $batch): ?array
{
    $content = json_decode($body, true)['choices'][0]['message']['content'] ?? null;
    if (!is_string($content)) {
        return null;
    }

    $start = strpos($content, '{');
    $end = strrpos($content, '}');
    $data = $start === false || $end === false ? null : json_decode(substr($content, $start, $end - $start + 1), true);
    if (!is_array($data)) {
        return null;
    }

    $out = [];
    foreach (array_keys($batch) as $n => $key) {
        if (is_string($data['k' . $n] ?? null)) {
            $out[$key] = $data['k' . $n];
        }
    }

    return $out;
}

/** @param array<string, string> $translated */
function writeLocale(string $source, string $target, array $translated): void
{
    $english = loadArray($source);
    $existing = is_file($target) ? loadArray($target) : [];
    $merged = merge($english, $existing, $translated, '');

    if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0o755, true);
    }

    file_put_contents($target, "<?php\n\nreturn " . export($merged, 0) . ";\n", LOCK_EX);
}

/** English order, the locale's own strings first, new translations next, English for anything still missing. */
function merge(array $english, array $existing, array $translated, string $prefix): array
{
    $out = [];
    foreach ($english as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix . "\0" . $key;
        $own = $existing[$key] ?? null;
        if (is_array($value)) {
            $out[$key] = merge($value, is_array($own) ? $own : [], $translated, $path);
        } elseif (is_string($own)) {
            $out[$key] = $own;
        } elseif (isset($translated[$path])) {
            $out[$key] = $translated[$path];
        } elseif (!is_string($value)) {
            $out[$key] = $value;
        }
    }

    foreach ($existing as $key => $value) {
        if (!array_key_exists($key, $out)) {
            $out[$key] = $value;
        }
    }

    return $out;
}

function export(mixed $value, int $depth): string
{
    if (!is_array($value)) {
        return is_string($value) ? "'" . strtr($value, ['\\' => '\\\\', "'" => "\\'"]) . "'" : var_export($value, true);
    }

    if ($value === []) {
        return '[]';
    }

    $pad = str_repeat('    ', $depth + 1);
    $lines = [];
    foreach ($value as $key => $item) {
        $lines[] = $pad . ( is_int($key) ? $key : export((string) $key, 0) ) . ' => ' . export($item, $depth + 1) . ',';
    }

    return "[\n" . implode("\n", $lines) . "\n" . str_repeat('    ', $depth) . ']';
}
