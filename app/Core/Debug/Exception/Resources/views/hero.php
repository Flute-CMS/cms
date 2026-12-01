<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var array<string, mixed> $hero
 */

$copy = $view->copyButton(...);

$path = static fn(string $short, string $full, ?string $href): string => $href !== null
    ? '<a class="fx-path" href="' . $view->e($href) . '" title="' . $view->e($full) . '">' . $view->e($short) . '</a>'
    : '<span class="fx-path" title="' . $view->e($full) . '">' . $view->e($short) . '</span>';

?>
<section class="fx-hero" id="fx-exception">
    <div class="fx-hero-meta">
        <span class="fx-status"><?= $view->icon('alert', 14) ?><?= $view->e($hero['status']) ?> · <?= $view->e(
            $hero['statusText'],
        ) ?></span>
        <time class="fx-time" datetime="<?= $view->e($hero['occurredAbs']) ?>" title="<?= $view->e(
            $hero['occurredAbs'],
        ) ?>"><?= $view->e($hero['occurredRel']) ?></time>
    </div>

    <h1 class="fx-class">
        <button type="button" data-fx-copy-text="<?= $view->e($hero['class']) ?>" title="<?= $view->te(
            'action.copy_class',
        ) ?>"><?= $view->e($hero['shortClass']) ?></button>
        <?php if ($hero['namespace'] !== ''): ?>
            <span class="fx-ns"><?= $view->e($hero['namespace']) ?></span>
        <?php endif ?>
        <?php if ($hero['wrapped'] !== []): ?>
            <span class="fx-wrapped"><?= $view->te('hero.wrapped', [
                'classes' => implode(', ', $hero['wrapped']),
            ]) ?></span>
        <?php endif ?>
    </h1>

    <p class="fx-message"><?= $view->e($hero['message']) ?></p>

    <?php if ($hero['hint'] !== null): ?>
        <div class="fx-hint">
            <span class="fx-hint-label"><?= $view->icon('wrench', 14) ?><?= $view->te('hint.label') ?></span>
            <p class="fx-hint-title"><?= $view->e($hero['hint']['title']) ?></p>
            <p class="fx-hint-text"><?= $view->e($hero['hint']['text']) ?></p>
            <?php if ($hero['hint']['command'] !== null): ?>
                <span class="fx-command">
                    <code><?= $view->e($hero['hint']['command']) ?></code>
                    <?= $copy($hero['hint']['command'], 'action.copy_command') ?>
                </span>
            <?php endif ?>
        </div>
    <?php endif ?>

    <dl class="fx-facts">
        <div class="fx-fact">
            <dt><?= $view->icon('target') ?><?= $view->te('hero.where') ?></dt>
            <dd>
                <?= $path($hero['locationShort'], $hero['location'], $hero['editorHref']) ?>
                <?= $copy($hero['location'], 'action.copy_path') ?>
                <?php if ($hero['thrown'] !== null): ?>
                    <span class="fx-aside"><?= $view->te('hero.thrown_in') ?> <span title="<?= $view->e(
                        $hero['thrown'],
                    ) ?>"><?= $view->e($hero['thrownShort']) ?></span></span>
                <?php endif ?>
            </dd>
        </div>

        <?php if ($hero['views'] !== []): ?>
            <div class="fx-fact">
                <dt><?= $view->icon('layout') ?><?= $view->te('hero.views') ?></dt>
                <dd>
                    <?php foreach ($hero['views'] as $bladeView): ?>
                        <?= $path($bladeView['short'], $bladeView['short'], $bladeView['href']) ?>
                    <?php endforeach ?>
                </dd>
            </div>
        <?php endif ?>

        <?php if ($hero['query'] !== null && $hero['query'] !== ''): ?>
            <div class="fx-fact">
                <dt><?= $view->icon('database') ?><?= $view->te('hero.query') ?></dt>
                <dd class="fx-fact-sql">
                    <pre class="fx-sql"><?= $view->e($hero['query']) ?></pre>
                    <?= $copy($hero['query'], 'action.copy_query') ?>
                </dd>
            </div>
        <?php endif ?>

        <?php if ($hero['url'] !== ''): ?>
            <div class="fx-fact">
                <dt><?= $view->icon('globe') ?><?= $view->te('hero.request') ?></dt>
                <dd>
                    <?php if ($hero['method'] !== ''): ?>
                        <span class="fx-method"><?= $view->e($hero['method']) ?></span>
                    <?php endif ?>
                    <span class="fx-path" title="<?= $view->e($hero['url']) ?>"><?= $view->e($hero['urlShort']) ?></span>
                    <?= $copy($hero['url'], 'action.copy_url') ?>
                </dd>
            </div>
        <?php endif ?>

        <div class="fx-fact">
            <dt><?= $view->icon('cpu') ?><?= $view->te('hero.environment') ?></dt>
            <dd class="fx-env">PHP <?= $view->e($hero['php']);
            if ($hero['flute'] !== null): ?>
                · Flute <?= $view->e($hero['flute']);
endif ?> · <?= $view->e($hero['env']) ?></dd>
        </div>
    </dl>

    <?php if ($hero['causes'] !== []): ?>
        <div class="fx-causes">
            <h2 class="fx-section-title"><?= $view->icon('link') ?><?= $view->te('chain.caused_by') ?></h2>
            <?php foreach ($hero['causes'] as $cause): ?>
                <button type="button" class="fx-cause" data-chain="<?= $view->e($cause['index']) ?>"
                    title="<?= $view->te('chain.show_trace') ?>">
                    <span class="fx-cause-class" title="<?= $view->e($cause['class']) ?>"><?= $view->e(
                        $cause['short'],
                    ) ?></span>
                    <span class="fx-cause-msg"><?= $view->e($cause['message']) ?></span>
                    <span class="fx-cause-loc"><?= $view->e($cause['locationShort']) ?></span>
                </button>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>
