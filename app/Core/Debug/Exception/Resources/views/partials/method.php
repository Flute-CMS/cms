<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var string $method
 */

?>
<span class="fx-method fx-method--<?= $view->e(strtolower($method)) ?>"><?= $view->e($method) ?></span>
