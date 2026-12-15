<?php

declare(strict_types = 1);

use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\Template\AssetBundler;
use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\ReleaseManifest;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

define('BASE_PATH', dirname(__DIR__, 2) . '/');

const MAX_UNPACKED = 100 * 1024 * 1024;

const DEFAULT_THEME = 'standard';

const BUNDLES = 'Resources/assets/bundles.json';

// Development files a site never needs; a module drops more with `export-ignore` in its .gitattributes.
const EXCLUDED = [
    'Tests/*',
    'tests/*',
    'Surfaces/*DemoData.php',
    'tsconfig.json',
    '*.d.ts',
    '*.md',
    '.gitignore',
    '.gitattributes',
    '*.zip',
    '*.DS_Store',
    'market/capture.json',
    'market/seed.sql',
    'market/seed.php',
    'bin/*',
    'tools/*',
    'scripts/*',
    'node_modules/*',
    'package.json',
    'package-lock.json',
    'bun.lock',
    'bun.lockb',
    'composer.lock',
    'phpunit.xml',
    'phpunit.xml.dist',
    '*.orig',
    '*.rej',
    '*.bak',
];

$options = [];
$dirArg = null;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(channel|out)=(.+)$/', $arg, $m)) {
        $options[$m[1]] = $m[2];
    } elseif ($arg === '--allow-dirty') {
        $options['allow-dirty'] = true;
    } elseif ($dirArg === null && !str_starts_with($arg, '--')) {
        $dirArg = $arg;
    } else {
        $dirArg = null;
        break;
    }
}

if ($dirArg === null) {
    fwrite(
        STDERR,
        "usage: php scripts/release/build-module.php <module-or-theme-dir> [--channel=stable|beta] [--out=<dir>] [--allow-dirty]\n",
    );
    exit(2);
}

/**
 * @param list<string> $args
 *
 * @return list<string> NUL-separated output of a git command run in the module
 */
function git(string $dir, array $args, ?string $input = null): array
{
    // Input goes through a file: written into a pipe, a long path list blocks once git fills its own output pipe.
    $stdin = tmpfile();
    if ($stdin === false) {
        throw new RuntimeException('cannot make a temporary file');
    }
    fwrite($stdin, (string) $input);
    rewind($stdin);
    $process = proc_open(
        ['git', '--no-optional-locks', '-C', $dir, ...$args],
        [0 => $stdin, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('cannot run git');
    }
    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('git ' . $args[0] . ' failed: ' . trim($error));
    }

    return array_values(array_filter(explode("\0", $output), static fn(string $s): bool => $s !== ''));
}

/**
 * The core's asset code reports a file it could not read or minify through logs() and carries on; for a package that
 * would ship readable sources, so here every such report stops the build.
 */
function logs(): object
{
    return new class {
        /** @param array<int, mixed> $arguments */
        public function __call(string $level, array $arguments): never
        {
            throw new RuntimeException((string) ( $arguments[0] ?? $level ));
        }
    };
}

/** @return list<string> globs of `package.remote`: files the platform serves instead of the package */
function remoteGlobs(array $module): array
{
    $globs = $module['package']['remote'] ?? [];
    if (!is_array($globs) || !array_is_list($globs) || array_filter($globs, is_string(...)) !== $globs) {
        throw new RuntimeException('module.json package.remote must be a list of globs');
    }

    return $globs;
}

/** Code and what the site reads to boot must ship in the package: only data and media may stay on the platform. */
function mayStayRemote(string $path): bool
{
    return (
        !preg_match('/\.(php|m?js)$/', $path)
        && !preg_match('#^database/#', $path)
        && !in_array($path, ['module.json', 'theme.json', BUNDLES, ModuleRemoteFiles::LIST], true)
    );
}

/**
 * Files of a folder without a repository of its own (themes live untracked in app/Themes), dot files left out.
 *
 * @return list<string>
 */
function filesOnDisk(string $dir): array
{
    $files = [];
    $walk = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $f): bool => !str_starts_with($f->getFilename(), '.'),
        ),
    );
    foreach ($walk as $file) {
        $files[] = substr($file->getPathname(), strlen($dir) + 1);
    }
    sort($files, SORT_STRING);

    return $files;
}

/**
 * What of a theme folder may be folded into a package: the rules of the package itself, applied to both themes.
 *
 * @return list<string>
 */
function themeFiles(string $dir, bool $allowDirty): array
{
    $files = filesOnDisk($dir);
    if (file_exists($dir . '/.git')) {
        if (!$allowDirty && git($dir, ['status', '--porcelain', '-z', '--untracked-files=no']) !== []) {
            throw new RuntimeException(
                basename($dir) . ' has uncommitted changes (pass --allow-dirty to build anyway)',
            );
        }
        $files = git($dir, ['ls-files', '-z']);
        $attrs = git($dir, ['check-attr', '-z', '--stdin', 'export-ignore'], implode("\0", $files) . "\0");
        $ignored = [];
        for ($i = 0; ( $i + 2 ) < count($attrs); $i += 3) {
            if ($attrs[$i + 2] === 'set') {
                $ignored[] = $attrs[$i];
            }
        }
        $files = array_values(array_diff($files, $ignored));
    }

    foreach ($files as $path) {
        for ($part = $path; $part !== '.' && $part !== ''; $part = dirname($part)) {
            if (is_link($dir . '/' . $part)) {
                throw new RuntimeException(basename($dir) . " holds a symlink: {$part}");
            }
        }
        if (!is_file($dir . '/' . $path)) {
            throw new RuntimeException("a tracked file is missing from the folder: {$path}");
        }
    }

    return $files;
}

/**
 * A theme that extends another one than the default would leave a site that lacks it without pages, so the package
 * carries the parent's files: styles in a folder of their own, the rest where the theme has no file of that name.
 *
 * @return string a temporary folder named as the theme
 */
function withParentTheme(string $dir, string $parent, bool $allowDirty): string
{
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/D', $parent)) {
        throw new RuntimeException('theme.json extends a theme with a bad name');
    }
    $source = dirname($dir) . '/' . $parent;
    if (is_link($source)) {
        throw new RuntimeException("{$parent} is a symlink");
    }
    $base = json_decode((string) @file_get_contents($source . '/theme.json'), true);
    if (!is_array($base) || !in_array($base['extends'] ?? DEFAULT_THEME, ['', DEFAULT_THEME], true)) {
        throw new RuntimeException("theme.json extends {$parent}, which is not a theme built on " . DEFAULT_THEME);
    }

    $key = basename($dir);
    $target = sys_get_temp_dir() . '/flute-theme-' . bin2hex(random_bytes(6)) . '/' . $key;
    $filesystem = new Filesystem();
    $read = static fn(string $file): string => (string) file_get_contents($file);
    $json = static fn(string $text): array => (array) json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    $text = static fn(array $data): string => (
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        . "\n"
    );
    $moved = static fn(string $bytes): string => str_replace(
        ["Themes/{$parent}/assets/sass/", "Themes/{$parent}/"],
        ["Themes/{$key}/assets/sass/{$parent}/", "Themes/{$key}/"],
        $bytes,
    );

    foreach (themeFiles($dir, $allowDirty) as $path) {
        $bytes = $read($dir . '/' . $path);
        $filesystem->dumpFile($target . '/' . $path, preg_match('/\.(scss|php)$/', $path) ? $moved($bytes) : $bytes);
    }

    foreach (themeFiles($source, $allowDirty) as $path) {
        if ($path === 'theme.json' || preg_match('#^(market|presets)/|^preview\.#', $path)) {
            continue;
        }
        $to = $target . '/' . preg_replace('#^assets/sass/#', "assets/sass/{$parent}/", $path);
        if (preg_match('#^lang/[^/]+\.json$#', $path) && is_file($to)) {
            $filesystem->dumpFile($to, $text([...$json($read($source . '/' . $path)), ...$json($read($to))]));
        } elseif (!is_file($to)) {
            $bytes = $read($source . '/' . $path);
            $filesystem->dumpFile($to, preg_match('/\.(scss|php)$/', $path) ? $moved($bytes) : $bytes);
        }
    }

    $own = $json($read($dir . '/theme.json'));
    $own['extends'] = DEFAULT_THEME;
    $own['frame'] = [...( $base['frame'] ?? [] ), ...( $own['frame'] ?? [] )];
    if (isset($base['scheme'])) {
        $own['scheme'] ??= $base['scheme'];
    }
    $filesystem->dumpFile($target . '/theme.json', $text(array_filter($own, static fn(mixed $v): bool => $v !== [])));

    return $target;
}

/** Scripts a bundle-only package replaces with its bundles; vendored libraries stay as they are. */
function isScriptSource(string $path): bool
{
    return (bool) preg_match('/\.m?js$/', $path) && !preg_match('#(^|/)vendor/#', $path);
}

/**
 * What a bundle-only package ships in place of its scripts: each bundle of BUNDLES built and minified by the core's
 * bundler into `dist/<name>.js`, and BUNDLES pointing its names at those files.
 *
 * @param array<string, true> $sources scripts left out of the package
 * @param array<string, true> $tracked
 *
 * @return array<string, string> package path => contents
 */
function prebuiltAssets(string $dir, array $sources, array $tracked): array
{
    $built = [];
    $bundled = [];

    if (isset($tracked[BUNDLES])) {
        $declared = json_decode((string) file_get_contents($dir . '/' . BUNDLES), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($declared) || array_is_list($declared)) {
            throw new RuntimeException(BUNDLES . ' must map bundle names to lists of files');
        }

        $public = sys_get_temp_dir() . '/flute-module-bundles-' . bin2hex(random_bytes(6));
        $shipped = [];

        try {
            $bundler = new AssetBundler(true, $public);
            foreach ($declared as $name => $list) {
                if (!preg_match('/^[\w.-]+$/', (string) $name) || !is_array($list) || $list === []) {
                    throw new RuntimeException(BUNDLES . " has a bad bundle: {$name}");
                }

                $files = [];
                foreach ($list as $file) {
                    $path = dirname(BUNDLES) . '/' . $file;
                    if (!is_string($file) || !str_ends_with($file, '.js') || !isset($tracked[$path])) {
                        throw new RuntimeException("bundle {$name} lists a script the module does not track: {$path}");
                    }
                    $files[] = $dir . '/' . $path;
                    $bundled[$path] = true;
                }

                $relative = $bundler->bundleJs($files) ?? throw new RuntimeException("bundle {$name} built nothing");
                $built[dirname(BUNDLES) . "/dist/{$name}.js"] = (string) file_get_contents($public . '/' . $relative);
                $shipped[$name] = ["dist/{$name}.js"];
            }
        } finally {
            ( new Filesystem() )->remove($public);
        }

        $built[BUNDLES] =
            json_encode($shipped, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    foreach (array_keys($sources) as $path) {
        if (!isset($bundled[$path])) {
            throw new RuntimeException("{$path} is in no bundle of " . BUNDLES . ': the package would lose it');
        }
    }

    foreach (array_keys($built) as $path) {
        if ($path !== BUNDLES && isset($tracked[$path])) {
            throw new RuntimeException("the built {$path} would replace a tracked file");
        }
    }

    return $built;
}

try {
    $dir = realpath($dirArg);
    if ($dir === false || !is_dir($dir)) {
        throw new RuntimeException("no such module folder: {$dirArg}");
    }

    $isTheme = !is_file($dir . '/module.json') && is_file($dir . '/theme.json');
    $descriptor = $isTheme ? 'theme.json' : 'module.json';
    $hasRepository = file_exists($dir . '/.git');
    if (!$hasRepository && !$isTheme) {
        throw new RuntimeException('the module folder is not a git repository of its own');
    }

    if (
        $hasRepository
        && !isset($options['allow-dirty'])
        && git($dir, ['status', '--porcelain', '-z', '--untracked-files=no']) !== []
    ) {
        throw new RuntimeException('the folder has uncommitted changes (pass --allow-dirty to build anyway)');
    }

    $module = json_decode((string) @file_get_contents($dir . '/' . $descriptor), true);
    if (!is_array($module)) {
        throw new RuntimeException("{$descriptor} is missing or broken");
    }
    foreach ($isTheme ? ['name', 'version'] : ['name', 'version', 'providers'] as $field) {
        if (empty($module[$field])) {
            throw new RuntimeException("{$descriptor} has no {$field}");
        }
    }
    $dependencies = is_array($module['dependencies'] ?? null) ? $module['dependencies'] : [];
    if (!is_string($dependencies['flute'] ?? null)) {
        throw new RuntimeException("{$descriptor} has no dependencies.flute");
    }
    // A theme is known by its folder: theme.json names it for people ("Game kit").
    $key = $isTheme ? basename($dir) : (string) ( $module['key'] ?? $module['name'] );
    $slug = strtolower($isTheme ? $key : (string) $module['name']);

    $parent = $isTheme ? $module['extends'] ?? $module['parent'] ?? '' : '';
    if (is_string($parent) && $parent !== '' && $parent !== DEFAULT_THEME) {
        $dir = $folded = withParentTheme($dir, $parent, isset($options['allow-dirty']));
        $hasRepository = false;
    }

    $tracked = $hasRepository ? git($dir, ['ls-files', '-z']) : filesOnDisk($dir);
    $ignored = [];
    if ($hasRepository) {
        // check-attr -z prints path, attribute, value triples.
        $attrs = git($dir, ['check-attr', '-z', '--stdin', 'export-ignore'], implode("\0", $tracked) . "\0");
        for ($i = 0; ( $i + 2 ) < count($attrs); $i += 3) {
            if ($attrs[$i + 2] === 'set') {
                $ignored[$attrs[$i]] = true;
            }
        }
    }

    $bundleOnly = ( $module['package']['bundle'] ?? false ) === true;
    $globs = remoteGlobs($module);
    $remote = [];
    $remoteBytes = [];
    $sources = [];
    $files = [];
    $contents = [];
    $size = 0;
    foreach ($tracked as $path) {
        $excluded = isset($ignored[$path]);
        foreach (EXCLUDED as $pattern) {
            $excluded = $excluded || fnmatch($pattern, $path) || fnmatch($pattern, basename($path));
        }
        if ($excluded) {
            continue;
        }

        $isRemote = str_starts_with($path, ModuleRemoteFiles::MARKET);
        foreach ($globs as $glob) {
            if (!fnmatch($glob, $path, FNM_PATHNAME)) {
                continue;
            }
            if (!mayStayRemote($path)) {
                throw new RuntimeException("{$path} matches package.remote but must ship in the package");
            }
            $isRemote = true;
        }
        if ($isRemote) {
            $bytes = (string) file_get_contents($dir . '/' . $path);
            $remote[$path] = ['sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)];
            $remoteBytes[$remote[$path]['sha256']] = $bytes;

            continue;
        }

        if ($bundleOnly && isScriptSource($path)) {
            $sources[$path] = true;

            continue;
        }

        if (preg_match('#^vendor/|(^|/)node_modules/#', $path) || str_starts_with(basename($path), '.env')) {
            throw new RuntimeException("the folder holds a file a package must not carry: {$path}");
        }

        $full = $dir . '/' . $path;
        if (is_link($full)) {
            throw new RuntimeException("the module tracks a symlink: {$path}");
        }
        if (!is_file($full)) {
            throw new RuntimeException("a tracked file is missing from the folder: {$path}");
        }

        $bytes = (string) file_get_contents($full);
        $size += strlen($bytes);
        if ($size > MAX_UNPACKED) {
            throw new RuntimeException('the module unpacks to more than 100 MB');
        }

        $files[$path] = hash('sha256', $bytes);
        $contents[$path] = $bytes;
    }

    foreach ($globs as $glob) {
        if (array_filter(array_keys($remote), static fn(string $path): bool => fnmatch(
            $glob,
            $path,
            FNM_PATHNAME,
        )) === []) {
            throw new RuntimeException("package.remote {$glob} matches no file the module tracks");
        }
    }
    if ($remote !== []) {
        if (in_array(ModuleRemoteFiles::LIST, $tracked, true)) {
            throw new RuntimeException('the module tracks ' . ModuleRemoteFiles::LIST . ', which the build writes');
        }
        ksort($remote, SORT_STRING);
        $list =
            json_encode(
                ['slug' => $slug, 'version' => (string) $module['version'], 'files' => $remote],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ) . "\n";
        $files[ModuleRemoteFiles::LIST] = hash('sha256', $list);
        $contents[ModuleRemoteFiles::LIST] = $list;
        $size += strlen($list);
    }

    if ($bundleOnly) {
        foreach (prebuiltAssets($dir, $sources, array_fill_keys($tracked, true)) as $path => $bytes) {
            $size += strlen($bytes) - strlen($contents[$path] ?? '');
            $files[$path] = hash('sha256', $bytes);
            $contents[$path] = $bytes;
        }
        if ($size > MAX_UNPACKED) {
            throw new RuntimeException('the module unpacks to more than 100 MB');
        }
    }
    ksort($files, SORT_STRING);

    $migrations = array_values(array_filter(
        array_keys($files),
        static fn(string $path): bool => (bool) preg_match('#^database/migrations/[^/]+\.php$#', $path),
    ));

    $requiredModules = new stdClass();
    foreach ((array) ( $dependencies['modules'] ?? [] ) as $name => $constraint) {
        $requiredModules->{strtolower((string) $name)} = $constraint;
    }

    $manifest = PackageManifest::fromArray([
        'format' => 1,
        'type' => $isTheme ? 'theme' : 'module',
        'slug' => $slug,
        'key' => $key,
        'version' => (string) $module['version'],
        'channel' => $options['channel'] ?? 'stable',
        'requires' => [
            'flute' => $dependencies['flute'],
            'php' => $dependencies['php'] ?? '>=8.2',
            'modules' => $requiredModules,
        ],
        'files' => (object) $files,
        'migrations' => $migrations,
    ]);

    $out = rtrim($options['out'] ?? dirname(__DIR__, 2) . '/storage/release/packages', '/');
    if (!is_dir($out) && !mkdir($out, 0o775, true) && !is_dir($out)) {
        throw new RuntimeException("cannot create {$out}");
    }

    $base = $out . '/' . $manifest->slug . '-' . $manifest->version;
    $partial = $base . '.zip.part';
    $zip = new ZipArchive();
    if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("cannot write {$partial}");
    }
    $zip->addFromString(ReleaseManifest::FILE, $manifest->canonicalJson());
    foreach (array_keys($files) as $path) {
        $zip->addFromString($manifest->key . '/' . $path, $contents[$path]);
    }
    if (!$zip->close() || !rename($partial, $base . '.zip')) {
        throw new RuntimeException("cannot write {$base}.zip");
    }

    if (file_put_contents($base . '.manifest.json', $manifest->canonicalJson()) === false) {
        throw new RuntimeException("cannot write {$base}.manifest.json");
    }

    // publish-package.php uploads these beside the archive; each is named by its hash, as the platform stores it.
    $filesystem = new Filesystem();
    $filesystem->remove($base . '.remote');
    foreach ($remoteBytes as $sha => $bytes) {
        $filesystem->dumpFile($base . '.remote/' . $sha, $bytes);
    }

    echo $base, '.zip: ', count($files), ' files, manifest sha256 ', $manifest->sha256();
    echo $remote === [] ? '' : ', ' . count($remote) . ' remote files in ' . $base . '.remote', "\n";
} catch (Throwable $e) {
    if (isset($partial) && is_file($partial)) {
        unlink($partial);
    }
    fwrite(STDERR, 'build-module: ' . $e->getMessage() . "\n");
    $failed = true;
}

if (isset($folded)) {
    ( new Filesystem() )->remove(dirname($folded));
}

exit(isset($failed) ? 1 : 0);
