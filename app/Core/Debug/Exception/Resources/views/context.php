<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var array<string, array{label: string, count: int|null, html: string}> $tabs
 */

$icons = [
    'request' => 'globe',
    'headers' => 'list',
    'body' => 'file',
    'session' => 'layers',
    'route' => 'target',
    'queries' => 'database',
    'app' => 'cpu',
];
// What is read first is open; the rest is one click away.
$open = ['request', 'route', 'queries'];

?>
<section class="fx-panel fx-context" id="fx-context">
    <header class="fx-panel-head">
        <h2><?= $view->icon('globe') ?><?= $view->te('context.title') ?></h2>
    </header>
    <?php foreach ($tabs as $key => $tab): ?>
        <details class="fx-sec"<?= in_array($key, $open, true) ? ' open' : '' ?>>
            <summary>
                <span class="fx-frame-chevron" aria-hidden="true"><?= $view->icon('chevron', 14) ?></span>
                <?= isset($icons[$key]) ? $view->icon($icons[$key], 15) : '' ?>
                <span class="fx-sec-label"><?= $view->e($tab['label']) ?></span>
                <?php if (( $tab['count'] ?? 0 ) > 0): ?>
                    <span class="fx-sec-count"><?= $view->e($tab['count']) ?></span>
                <?php endif ?>
            </summary>
            <div class="fx-sec-body"><?= $tab['html'] ?></div>
        </details>
    <?php endforeach ?>
</section>
