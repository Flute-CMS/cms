<?php

/**
 * A frame opens in place: exception.js fills its body with the source and arguments from the boot payload.
 *
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var list<array<string, mixed>> $frames
 * @var int $open
 */

?>
<?php if ($frames === []): ?>
    <div class="fx-empty fx-empty--pad"><?= $view->te('trace.empty') ?></div>
<?php endif ?>
<?php foreach ($frames as $frame): ?>
    <div class="fx-frame<?= $frame['vendor'] ? ' is-vendor' : '' ?><?= $frame['index'] === $open
        ? ' is-open'
        : '' ?>" data-frame="<?= $view->e($frame['index']) ?>" data-chain="<?= $view->e($frame['chain']) ?>">
        <button type="button" class="fx-frame-head" aria-expanded="<?= $frame['index'] === $open
            ? 'true'
            : 'false' ?>" title="<?= $view->e($frame['location']) ?>">
            <span class="fx-frame-chevron" aria-hidden="true"><?= $view->icon('chevron', 14) ?></span>
            <span class="fx-frame-kind" aria-hidden="true"><?= $view->icon($frame['icon'], 14) ?></span>
            <span class="fx-frame-call"><?= $view->e($frame['shortCall']) ?></span>
            <span class="fx-frame-loc"><?= $view->e($frame['locationShort']) ?></span>
        </button>
        <div class="fx-frame-body"></div>
    </div>
<?php endforeach ?>
