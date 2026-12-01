<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var list<array<string, mixed>> $queries
 */

?>
<?php foreach (array_values($queries) as $i => $query): ?>
    <?php if (!is_array($query)) {
        continue;
    } ?>
    <div class="fx-query">
        <div class="fx-query-meta">
            <span class="fx-arg-idx">#<?= $view->e($i + 1) ?></span>
            <?php if (isset($query['time'])): ?>
                <span class="fx-query-time"><?= $view->e(round((float) $query['time'], 2)) ?> ms</span>
            <?php endif ?>
        </div>
        <pre class="fx-pre"><?= $view->e($query['query'] ?? '') ?></pre>
    </div>
<?php endforeach ?>
