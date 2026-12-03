<?php

declare(strict_types = 1);

/**
 *   php .github/scripts/merge-coverage.php <directory with *.cov> <output directory>
 *
 * Merges the reports PHPUnit wrote with --coverage-php, one per process, into a Clover file and a text summary.
 * Uses the project's own php-code-coverage: a .cov file is a serialized object of that version.
 */

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\Text;
use SebastianBergmann\CodeCoverage\Report\Thresholds;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$source = $argv[1] ?? '';
$target = $argv[2] ?? '';
$files = $source === '' ? [] : glob($source . '/*.cov');

if ($target === '' || $files === [] || $files === false) {
    fwrite(STDERR, "Usage: merge-coverage.php <directory with *.cov> <output directory>; no reports found.\n");
    exit(1);
}

$merged = null;

foreach ($files as $file) {
    $coverage = require $file;

    if (!$coverage instanceof CodeCoverage) {
        fwrite(STDERR, "{$file} is not a coverage report.\n");
        exit(1);
    }

    if ($merged === null) {
        $merged = $coverage;

        continue;
    }

    $merged->merge($coverage);
}

if (!is_dir($target) && !mkdir($target, 0o775, true)) {
    fwrite(STDERR, "Cannot create {$target}.\n");
    exit(1);
}

( new Clover() )->process($merged, $target . '/clover.xml');
file_put_contents($target . '/summary.txt', ( new Text(Thresholds::default(), false, true) )->process($merged));

printf("Merged %d reports into %s.\n", count($files), $target);
