<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var list<array<string, mixed>> $chain
 * @var array<string, mixed> $active
 */

$last = count($chain) - 1;

?>
<section class="fx-panel fx-trace" id="fx-stack">
    <header class="fx-panel-head">
        <h2><?= $view->icon('layers') ?><?= $view->te('trace.title') ?></h2>
        <span class="fx-count" id="fx-frame-count"><?= $view->e($chain[0]['count'] ?? '') ?></span>
        <label class="fx-switch">
            <input type="checkbox" id="fx-show-vendor">
            <span class="fx-switch-track" aria-hidden="true"></span>
            <?= $view->te('trace.show_vendor') ?>
        </label>
    </header>

    <?php if ($last > 0): ?>
        <div class="fx-chain" id="fx-chain">
            <?php foreach ($chain as $link): ?>
                <button type="button" class="fx-chain-btn<?= $link['index'] === 0 ? ' is-active' : '' ?>"
                    data-chain="<?= $view->e($link['index']) ?>" title="<?= $view->e($link['class']) ?>">
                    <span class="fx-chain-name"><?= $view->e($link['short']) ?></span>
                    <span class="fx-chain-tag"><?= $view->te(
                        $link['index'] === 0
                            ? 'chain.thrown'
                            : ( $link['index'] === $last ? 'chain.root' : 'chain.link' ),
                    ) ?></span>
                </button>
            <?php endforeach ?>
        </div>
    <?php endif ?>

    <div class="fx-frames" id="fx-frames">
        <?php foreach ($chain as $link): ?>
            <div class="fx-chain-pane" data-chain-pane="<?= $view->e($link['index']) ?>"<?= $link['index'] === 0
                ? ''
                : ' hidden' ?>>
                <?php if ($link['index'] > 0): ?>
                    <p class="fx-chain-note"><?= $view->e($link['message']) ?></p>
                <?php endif ?>
                <?= $view->render('partials/frames', [
                    'frames' => $link['items'],
                    'open' => $link['index'] === 0 ? $active['frame'] : -1,
                ]) ?>
            </div>
        <?php endforeach ?>
    </div>

    <template id="fx-tpl-actions">
        <span class="fx-frame-actions">
            <a class="fx-btn fx-btn--sm" data-fx-editor href="#"><?= $view->icon('external', 13) ?><?= $view->te(
                'action.open_editor',
            ) ?></a>
            <?= $view->copyButton('', 'action.copy_path') ?>
        </span>
    </template>
</section>
