<?php

/**
 * @var \Flute\Core\Debug\Exception\FluteExceptionView $view
 * @var array<string, mixed> $ctx
 * @var array<string, mixed> $head
 * @var string $css
 * @var string $js
 */

?>
<!DOCTYPE html>
<html lang="<?= $view->e($view->lang()->locale()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="color-scheme" content="light dark">
<title><?= $view->e($head['title']) ?></title>
<?= $css ?>
<script<?= \Flute\Core\Http\CspNonce::attribute() ?>>(function(){try{var t=localStorage.getItem("flute-exception-theme");
if(t!=="light"&&t!=="dark")t=window.matchMedia("(prefers-color-scheme:dark)").matches?"dark":"light";
document.documentElement.dataset.fxPref=t;}catch(e){}})();</script>
</head>
<body id="flute-exception">
<script<?= \Flute\Core\Http\CspNonce::attribute() ?>>(function(){var b=document.getElementById("flute-exception");
if(b)b.setAttribute("data-theme",document.documentElement.dataset.fxPref||"light");})();</script>
<div class="fx-shell">
<?= $view->render('topbar') ?>
<main class="fx-main">
<?= $view->render('hero', ['hero' => $head['hero']]) ?>
<?= $view->render('workbench', ['chain' => $head['chainPanels'], 'active' => $head['activeFrame']]) ?>
<?= $view->render('context', ['tabs' => $head['tabs']]) ?>
</main>
</div>
<?= $js ?>
</body>
</html>
