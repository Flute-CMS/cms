<?php

declare(strict_types = 1);

use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\ReleaseManifest;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The platform signs the package with its `packages` key once it has checked the draft: nothing here signs.
$usage =
    'usage: php scripts/release/publish-package.php <zip> <manifest.json> --api=<base> --token-file=<path>'
    . " [--changelog=<md>] [--author] [--dry-run]\n";

$refusals = [
    'account_inactive' => 'this account cannot publish',
    'code_file_too_large' => 'a code file is too large to be reviewed',
    'email_unconfirmed' => 'confirm the e-mail of the Flute account first',
    'encoded_code' => 'the archive holds encoded PHP; send readable source',
    'forbidden_file' => 'the archive holds a file type the catalogue does not take',
    'php_outside_php_file' => 'a file that is not .php holds a PHP tag',
    'remote_not_market' => 'only the files of market/ may stay outside the archive',
    'terms_required' => 'accept the author terms in the Flute account first',
    'too_many_pending' => 'too many versions wait for review; wait for a decision or withdraw one',
    'unknown_product' => 'the account of this token has no resource with this slug; create it in the Flute account',
    'version_exists' => 'this version was already sent',
    'version_not_newer' => 'the version is not newer than the published one',
];

$positional = [];
$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(api|token-file|changelog)=(.+)$/', $arg, $m)) {
        $options[$m[1]] = $m[2];
    } elseif ($arg === '--dry-run' || $arg === '--author') {
        $options[substr($arg, 2)] = true;
    } elseif (!str_starts_with($arg, '--')) {
        $positional[] = $arg;
    } else {
        $positional = [];
        break;
    }
}

if (count($positional) !== 2 || !isset($options['api'], $options['token-file'])) {
    fwrite(STDERR, $usage);
    exit(2);
}

[$zipPath, $manifestPath] = $positional;

try {
    $manifestJson = (string) @file_get_contents($manifestPath);
    $manifest = PackageManifest::fromJson($manifestJson);

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException("cannot open {$zipPath}");
    }
    $inside = $zip->getFromName(ReleaseManifest::FILE);
    $list = $zip->getFromName($manifest->key . '/' . ModuleRemoteFiles::LIST);
    $zip->close();
    if ($inside === false || PackageManifest::fromJson($inside)->sha256() !== $manifest->sha256()) {
        throw new RuntimeException('the archive does not carry this manifest as its flute-release.json');
    }

    // build-module.php leaves the files of package.remote beside the archive, each named by its hash.
    $remote = [];
    foreach ($list === false ? [] : json_decode($list, true, 16, JSON_THROW_ON_ERROR)['files'] ?? [] as $entry) {
        $path = preg_replace('/\.zip$/', '', $zipPath) . '.remote/' . $entry['sha256'];
        if (@filesize($path) !== $entry['size'] || hash_file('sha256', $path) !== $entry['sha256']) {
            throw new RuntimeException("{$path} is missing or is not the file the package lists");
        }
        $remote[$entry['sha256']] = ['path' => $path, 'size' => $entry['size']];
    }

    $size = (int) filesize($zipPath);
    $sha256 = (string) hash_file('sha256', $zipPath);
    $changelog = isset($options['changelog']) ? (string) @file_get_contents($options['changelog']) : '';
    // An author's token sends the package to the owner's review instead of the draft list.
    $routes = rtrim($options['api'], '/') . ( isset($options['author']) ? '/v2/author/release' : '/internal/release' );
    $release = [
        'slug' => $manifest->slug,
        'version' => $manifest->version,
        'channel' => $manifest->channel,
        'size' => $size,
        'sha256' => $sha256,
    ];
    $draft = static fn(string $artifactUrl): array => $release
    + [
        'manifest_sha256' => $manifest->sha256(),
        'manifest' => json_decode($manifest->canonicalJson(), false, 64, JSON_THROW_ON_ERROR),
        'artifact_url' => $artifactUrl,
        'changelog_md' => $changelog,
    ];

    $fileUpload = static fn(string $sha, int $bytes): array => [
        'slug' => $manifest->slug,
        'version' => $manifest->version,
        'sha256' => $sha,
        'size' => $bytes,
    ];

    if (isset($options['dry-run'])) {
        foreach ($remote as $sha => $file) {
            echo
                json_encode([
                    'method' => 'POST',
                    'url' => $routes . '/file-upload-url',
                    'body' => $fileUpload($sha, $file['size']),
                ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                "\n"
            ;
        }
        foreach ([
            ['method' => 'POST', 'url' => $routes . '/upload-url', 'body' => $release],
            ['method' => 'PUT', 'url' => '<put_url>', 'body' => ['bytes' => $size]],
            ['method' => 'POST', 'url' => $routes, 'body' => $draft('<artifact_url>')],
        ] as $request) {
            echo json_encode($request, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
        }
        exit(0);
    }

    $token = trim((string) @file_get_contents($options['token-file']));
    if ($token === '') {
        throw new RuntimeException('the token file is empty or unreadable');
    }

    $http = new Client(['timeout' => 120, 'http_errors' => true]);
    $auth = ['Authorization' => 'Bearer ' . $token];

    // Before the draft: the platform refuses a package whose remote files it does not hold.
    foreach ($remote as $sha => $file) {
        $slot = json_decode(
            (string) $http->post($routes . '/file-upload-url', [
                'headers' => $auth,
                'json' => $fileUpload($sha, $file['size']),
            ])->getBody(),
            true,
            16,
            JSON_THROW_ON_ERROR,
        );
        if (!is_string($slot['put_url'] ?? null)) {
            throw new RuntimeException('the platform gave no upload address for ' . $sha);
        }
        $http->put($slot['put_url'], [
            'body' => fopen($file['path'], 'rb'),
            'headers' => ['Content-Length' => (string) $file['size']],
        ]);
    }
    $upload = json_decode(
        (string) $http->post($routes . '/upload-url', [
            'headers' => $auth,
            'json' => $release,
        ])->getBody(),
        true,
        16,
        JSON_THROW_ON_ERROR,
    );
    if (!is_string($upload['put_url'] ?? null) || !is_string($upload['artifact_url'] ?? null)) {
        throw new RuntimeException('the platform gave no upload address');
    }

    $http->put($upload['put_url'], [
        'body' => fopen($zipPath, 'rb'),
        'headers' => ['Content-Length' => (string) $size],
    ]);
    $created = json_decode(
        (string) $http->post($routes, [
            'headers' => $auth,
            'json' => $draft($upload['artifact_url']),
        ])->getBody(),
        true,
        16,
        JSON_THROW_ON_ERROR,
    );

    echo
        isset($options['author']) ? 'sent for review, submission ' : 'draft ',
        $created['id'] ?? '?',
        ' ',
        $manifest->slug,
        ' ',
        $manifest->version,
        ': ',
        $created['status'] ?? '?',
        "\n"
    ;
} catch (BadResponseException $e) {
    // The platform's refusals are a flat {"error": reason}, with "file" when one archive entry caused it.
    $refusal = json_decode((string) $e->getResponse()->getBody(), true);
    $reason = is_array($refusal) && is_string($refusal['error'] ?? null) ? $refusal['error'] : null;
    $file = is_array($refusal) && is_string($refusal['file'] ?? null) ? ' (' . $refusal['file'] . ')' : '';
    fwrite(
        STDERR,
        'publish-package: '
        . ( $reason === null ? $e->getMessage() : 'refused: ' . ( $refusals[$reason] ?? $reason ) . $file )
        . "\n",
    );
    exit(1);
} catch (Throwable $e) {
    // A Guzzle message quotes the request line, never its headers: the token stays out of it.
    fwrite(STDERR, 'publish-package: ' . $e->getMessage() . "\n");
    exit(1);
}
