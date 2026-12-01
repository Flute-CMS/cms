<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 */

?>
<header class="fx-topbar">
    <div class="fx-topbar-in">
        <span class="fx-brand"><span class="fx-brand-mark"><?= $view->icon('flute', 16) ?></span>Flute <em><?= $view->te(
            'topbar.brand',
        ) ?></em></span>
        <div class="fx-topbar-right">
            <button type="button" class="fx-btn fx-btn--accent" data-fx-copy="ai"><?= $view->icon(
                'sparkles',
                14,
            ) ?><?= $view->te('topbar.copy_ai') ?></button>
            <button type="button" class="fx-btn fx-btn--minor" data-fx-copy="markdown"><?= $view->icon(
                'file',
                14,
            ) ?><?= $view->te('topbar.copy_md') ?></button>
            <a class="fx-btn fx-btn--minor" href="/admin/diagnostics/errors"><?= $view->icon('list', 14) ?><?= $view->te(
                'topbar.errors',
            ) ?></a>
            <button type="button" class="fx-icon-btn" data-fx-theme-toggle
                title="<?= $view->te('topbar.theme') ?>" aria-label="<?= $view->te('topbar.theme') ?>">
                <svg class="fx-icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M21 14.5A8.5 8.5 0 1 1 9.5 3 7 7 0 0 0 21 14.5z"/></svg>
                <svg class="fx-icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
            <button type="button" class="fx-btn" data-fx-close hidden><?= $view->te('topbar.close') ?></button>
        </div>
    </div>
</header>
