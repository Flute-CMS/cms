<?php
defined('FLUTE_SETUP_ROOT') || exit;

// With the bridge on, the site's own assets answer from the web root.
$assetBase = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/')
    . ($bridgeActive ? '/assets' : '/public/assets');
$languages = array_column(array_filter($langOptions, static fn (array $o): bool => $o['full']), null, 'code');
$currentLanguage = $languages[$setupLang] ?? $languages['en'];
// Inlined: a server that sends every request to this file cannot hand out the image itself.
$flag = static function (string $code): string {
    $svg = @file_get_contents(dirname(__DIR__) . '/public/assets/img/langs/' . $code . '.svg');

    return $svg ? '<img src="data:image/svg+xml;base64,' . base64_encode($svg) . '" alt="" width="20" height="14">' : '';
};

$copyIcons = '<svg class="i-copy" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5.5 15H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v.5"/></svg>'
    . '<svg class="i-done" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
$warnIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4.5M12 16h.01"/></svg>';

// Lets a long path wrap at its slashes instead of mid-word.
$path = static fn (string $value): string => str_replace('/', '/<wbr>', $e($value));

$hasPrimary = $canBridge || $oneClickFixIds;
?>
<!DOCTYPE html>
<html lang="<?= $e($t('meta.html_lang')) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title><?= $e($t('meta.title')) ?></title>
<?php require __DIR__ . '/styles.php'; ?>
</head>
<body>
<div class="app">
    <section class="left">
        <header class="top">
            <span class="brand"><?= $fluteLogoSvg ?>Flute</span>
            <?php if (count($languages) > 1): ?>
                <details class="lang">
                    <summary aria-label="<?= $e($t('lang.label')) ?>"><?= $flag($currentLanguage['code']) ?><?= $e($currentLanguage['name']) ?></summary>
                    <div class="lang-menu">
                        <?php foreach ($languages as $opt): ?>
                            <a href="?lang=<?= $e($opt['code']) ?>"<?= $opt['code'] === $setupLang ? ' aria-current="true"' : '' ?>><?= $flag($opt['code']) ?><?= $e($opt['name']) ?></a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </header>

        <main class="main">
            <h1><?= $e($t('ui.h1')) ?></h1>
            <p class="lead"><?= $e($t('ui.lead')) ?></p>

            <span class="label"><?= $e($t('ui.root_label')) ?></span>
            <div class="path">
                <code><?= $path($publicPathFwd) ?></code>
                <button class="icon-btn" type="button" data-copy="<?= $e($publicPathFwd) ?>" title="<?= $e($t('ui.copy')) ?>" aria-label="<?= $e($t('ui.copy')) ?>"><?= $copyIcons ?></button>
            </div>
            <p class="was"><?= $e($t('ui.now')) ?> <code><?= $path($currentPath) ?></code></p>

            <div id="notices">
                <?php if ($htaccessIgnoredHint): ?>
                    <div class="notice"><?= $warnIcon ?><span><?= $e($t('ui.warn_htaccess')) ?></span></div>
                <?php endif; ?>
                <?php if ($missingExtensions): ?>
                    <div class="notice"><?= $warnIcon ?><span><?= $e($t('ui.warn_ext', ['list' => implode(', ', $missingExtensions)])) ?></span></div>
                <?php endif; ?>
            </div>

            <div class="actions">
                <?php if ($canBridge): ?>
                    <button class="btn" id="universal" type="button"><?= $e($t('ui.universal_btn')) ?></button>
                <?php elseif ($oneClickFixIds): ?>
                    <button class="btn" id="oneclick" type="button" data-fixes="<?= $e(implode(',', $oneClickFixIds)) ?>"><?= $e($t('ui.fix_btn')) ?></button>
                <?php endif; ?>
                <button class="btn<?= $hasPrimary ? ' btn--quiet' : '' ?>" id="recheck" type="button"><?= $e($t('ui.check_again')) ?></button>
            </div>
            <p class="status" id="oc-note" role="status"></p>
            <?php if ($canBridge): ?>
                <p class="hint" id="primary-hint"><?= $e($t('ui.universal_d')) ?></p>
            <?php elseif ($oneClickFixIds): ?>
                <p class="hint"><?= $e($t('ui.fix_d')) ?></p>
            <?php elseif ($needsRestart): ?>
                <p class="hint"><?= $e($t('ui.restart_d')) ?></p>
            <?php endif; ?>

            <details class="tools" id="tools">
                <summary>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    <?= $e($t('ui.tools_title')) ?>
                </summary>
                <div class="tools-body">
                    <p class="hint" id="fix-hint"></p>
                    <div class="fix-list" id="fix-list"></div>
                    <div class="actions">
                        <button class="btn btn--quiet btn--small" id="autofix" type="button"><?= $e($t('ui.apply_selected')) ?></button>
                    </div>
                    <p class="status" id="fix-note" role="status"></p>
                </div>
            </details>
        </main>

        <footer class="foot">
            <span><?= $serverName === 'Unknown' ? '' : $e($serverName) . ' · ' ?>PHP <?= $e($phpVersion) ?></span>
            <a href="<?= $e($supportUrl) ?>" target="_blank" rel="noopener">flute-cms.com</a>
            <a href="<?= $e($communityUrl) ?>" target="_blank" rel="noopener">Discord</a>
        </footer>
    </section>

    <aside class="stage">
        <div class="guide">
            <span class="over"><?= $e($t('ui.guide_over')) ?></span>
            <div class="guide-head">
                <span class="mark" id="guide-mark"></span>
                <h2 id="guide-name"></h2>
                <button class="link" id="guide-change" type="button" aria-expanded="false" aria-controls="picker"></button>
            </div>
            <div class="picker" id="picker" hidden>
                <?php foreach ($serverCatalog as $srv): ?>
                    <button class="tile" type="button" data-server="<?= $e($srv['key']) ?>" aria-pressed="<?= $srv['key'] === $detectedCatalogKey ? 'true' : 'false' ?>">
                        <span class="mark"><?= $srv['icon'] ?></span>
                        <span><?= $e($srv['name']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <ol class="steps" id="steps"></ol>
            <ul class="notes" id="notes"></ul>
        </div>
    </aside>
</div>
<template id="copy-icons"><?= $copyIcons ?></template>
<template id="warn-icon"><?= $warnIcon ?></template>
<?php require __DIR__ . '/app.php'; ?>
</body>
</html>
