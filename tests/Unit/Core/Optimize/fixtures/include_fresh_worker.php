<?php

// Runs with -d opcache.enable_cli=1 -d opcache.validate_timestamps=0|1 -d opcache.file_update_protection=2:
// pins the young-file seam against real OPcache — a repeated young read must hit the cache, view code
// must execute with the protection back on (and never bake a mid-write third-party file), the warm
// must compile without executing, and a same-second rewrite must serve fresh under both timestamp
// modes, the Blade publication included. Prints PASS or FAIL: <reason>.

require $argv[1] . '/vendor/autoload.php';

use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Template\CompiledViewFilesystem;

$fail = static function (string $reason): void {
    echo "FAIL: {$reason}\n";
    exit(1);
};

if (!function_exists('opcache_is_script_cached')) {
    $fail('the opcache extension is not loaded');
}

$ts = ini_get('opcache.validate_timestamps');
$ts === '0' || $ts === '1' || $fail('expected validate_timestamps 0 or 1, got ' . $ts);
ini_get('opcache.file_update_protection') === '2' || $fail('expected the default protection value 2');

$dir = sys_get_temp_dir() . '/flute-includefresh-' . bin2hex(random_bytes(6));
mkdir($dir) || $fail('cannot create ' . $dir);

$hits = static function (string $path): int {
    $real = (string) realpath($path);
    foreach (opcache_get_status(true)['scripts'] as $script) {
        if ($script['full_path'] === $real) {
            return (int) $script['hits'];
        }
    }

    return -1;
};

$writeAtomic = static function (string $path, string $content) use ($fail, $dir): void {
    $temp = $dir . '/.tmp-' . bin2hex(random_bytes(4));
    file_put_contents($temp, $content) !== false || $fail('cannot write ' . $temp);
    rename($temp, $path) || $fail('cannot publish ' . $path);
    clearstatcache(true, $path);
};

try {
    $repeat = "{$dir}/repeat.php";
    $writeAtomic($repeat, '<?php return "repeat";');
    CompiledPaths::includeFresh($repeat, static fn() => include $repeat) === 'repeat'
        || $fail('includeFresh lost the include result');
    $afterFirst = $hits($repeat);
    CompiledPaths::includeFresh($repeat, static fn() => include $repeat) === 'repeat'
        || $fail('a repeated young include lost the include result');
    $hits($repeat) > $afterFirst || $fail('a repeated young include did not hit the cache');
    opcache_is_script_cached($repeat) || $fail('a young atomically written file was not cached');

    $plain = "{$dir}/plain.php";
    $writeAtomic($plain, '<?php return "plain";');
    include $plain;
    opcache_is_script_cached($plain) && $fail('the protection no longer refuses a plain young include');

    $log = "{$dir}/exec.log";
    @unlink($log);
    $torn = "{$dir}/torn-thirdparty.php";
    file_put_contents($torn, "<?php return 'torn';");
    $inner = "{$dir}/inner.php";
    $writeAtomic(
        $inner,
        '<?php file_put_contents('
        . var_export($log, true)
        . ', "inner ini=" . ini_get("opcache.file_update_protection") . "\n", FILE_APPEND);'
        . ' $x = include '
        . var_export($torn, true)
        . ';'
        . ' file_put_contents('
        . var_export($log, true)
        . ', "after ini=" . ini_get("opcache.file_update_protection") . "\n", FILE_APPEND);'
        . ' return "inner" . $x;',
    );
    $outer = "{$dir}/outer.php";
    $writeAtomic(
        $outer,
        '<?php $b = \Flute\Core\Optimize\CompiledPaths::includeFresh('
        . var_export($inner, true)
        . ', fn() => include '
        . var_export($inner, true)
        . '); return "outer" . $b;',
    );
    CompiledPaths::includeFresh($outer, static fn() => include $outer) === 'outerinnertorn'
        || $fail('nested execution lost a value');
    $lines = (string) file_get_contents($log);
    str_contains($lines, 'inner ini=2') || $fail('view code executed with the protection lifted');
    str_contains($lines, 'after ini=2') || $fail('the protection did not return before further execution');
    opcache_is_script_cached($torn) && $fail('a mid-write third-party file was baked into the cache');

    $marker = "{$dir}/warm.marker";
    @unlink($marker);
    $side = "{$dir}/side.php";
    $writeAtomic($side, '<?php file_put_contents(' . var_export($marker, true) . ", 'ran'); return 'side';");
    CompiledPaths::warmFresh($side);
    is_file($marker) && $fail('the warm executed the file');
    opcache_is_script_cached($side) || $fail('the warm did not cache a young file');
    $value = include $side;
    $value === 'side' && is_file($marker) || $fail('the include after the warm did not execute');

    $t0 = time();
    $rewrite = "{$dir}/rewrite.php";
    CompiledPaths::writeAtomic($rewrite, '<?php return "v1";');
    touch($rewrite, $t0);
    CompiledPaths::includeFresh($rewrite, static fn() => include $rewrite) === 'v1'
        || $fail('the first rewrite content was lost');
    CompiledPaths::writeAtomic($rewrite, '<?php return "v2";');
    touch($rewrite, $t0);
    CompiledPaths::includeFresh($rewrite, static fn() => include $rewrite) === 'v2'
        || $fail('a same-second rewrite kept serving its previous content');

    $disk = new CompiledViewFilesystem();
    $blade = "{$dir}/blade.php";
    $old = time() - 300;
    $disk->replace($blade, '<?php return "b1";');
    touch($blade, $old);
    $value = include $blade;
    $value === 'b1' || $fail('the aged compiled view was not served');
    opcache_is_script_cached($blade) || $fail('the aged compiled view was not cached');
    $disk->replace($blade, '<?php return "b2";');
    touch($blade, $old);
    $value = CompiledPaths::includeFresh($blade, static fn() => include $blade);
    $value === 'b2' || $fail('the Blade publication kept the previously compiled view in OPcache');

    $throwing = "{$dir}/throwing.php";
    $writeAtomic($throwing, '<?php throw new RuntimeException("boom");');
    try {
        CompiledPaths::includeFresh($throwing, static fn() => include $throwing);
        $fail('the include exception was swallowed');
    } catch (RuntimeException) {
        ini_get('opcache.file_update_protection') === '2'
            || $fail('the protection ini was not restored while the include threw');
    }

    echo "PASS\n";
} finally {
    foreach (glob($dir . '/*') ?: [] as $entry) {
        @unlink($entry);
    }
    @rmdir($dir);
}
