<?php

return array(
    'cache' => array(
        'path' => \Flute\Core\Template\Template::compiledDirectory(),
    ),
    // Seconds a page read ahead on hover stays ready for the click (0 — off).
    'prefetch_ttl' => 30,
);
