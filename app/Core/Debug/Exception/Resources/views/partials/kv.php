<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var array<string, mixed> $rows
 * @var list<string> $htmlKeys
 */

?>
<div class="fx-kv-table">
    <?php foreach ($rows as $label => $value): ?>
        <div class="fx-kv">
            <span class="fx-kv-label"><?= $view->e($label) ?></span>
            <div class="fx-kv-value"><?= in_array((string) $label, $htmlKeys, true)
                ? $value
                : nl2br($view->e($view->pretty($value))) ?></div>
        </div>
    <?php endforeach ?>
</div>
