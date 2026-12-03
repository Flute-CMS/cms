<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var list<array<string, mixed>> $code
 */

?>
<?php if ($code === []): ?>
    <div class="fx-empty fx-empty--pad"><?= $view->te('code.empty') ?></div>
<?php endif ?>
<?php foreach ($code as $row): ?>
    <div class="fx-line<?= !empty($row['highlight']) ? ' hl' : '' ?>">
        <span class="fx-ln"><?= $view->e((int) ( $row['no'] ?? 0 )) ?></span>
        <pre class="fx-code"><?= ( $row['html'] ?? '' ) !== '' ? $row['html'] : $view->e($row['code'] ?? '') ?></pre>
    </div>
<?php endforeach ?>
