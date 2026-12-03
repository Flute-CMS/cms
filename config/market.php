<?php

return [
    // Game item prices for modules that show them (skins, cases, shop items). Fetched only by the scheduled task.
    'enabled' => true,
    // skinport = the whole market of a game in one request, no key; steam = Steam Community Market, a few names per run.
    'source' => 'skinport',
    'currency' => 'RUB',
    // A full refresh at most this often; a Steam name is asked again after the same time.
    'refresh_minutes' => 30,
    'steam_per_run' => 10,
];
