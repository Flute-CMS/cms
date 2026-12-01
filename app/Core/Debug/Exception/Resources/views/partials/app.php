<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var array<string, string> $groups
 */

?>
<div class="fx-app-grid">
    <?php foreach ($groups as $title => $html): ?>
        <div>
            <h4 class="fx-sub"><?= $view->e($title) ?></h4>
            <?= $html ?>
        </div>
    <?php endforeach ?>
</div>
