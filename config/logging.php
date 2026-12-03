<?php

return array(
    'retention_days' => 31,
    // Per-file ceiling in MB; an oversized log is trimmed to its newest half. 0 disables.
    'max_file_size_mb' => 64,
    'loggers' => array(
        'flute' => array(
            'path' => path('storage/logs/flute.log'),
            'level' => 200,
        ),
        'modules' => array(
            'path' => path('storage/logs/modules.log'),
            'level' => 200,
        ),
        'templates' => array(
            'path' => path('storage/logs/templates.log'),
            'level' => 200,
        ),
        'database' => array(
            'path' => path('storage/logs/database.log'),
            'level' => 200,
        ),
        'cron' => array(
            'path' => path('storage/logs/cron.log'),
            'level' => 200,
        ),
        'security' => array(
            'path' => path('storage/logs/security.log'),
            'level' => 200,
        ),
        'platform' => array(
            'path' => path('storage/logs/platform.log'),
            'level' => 200,
        ),
        'sections' => array(
            'path' => path('storage/logs/sections.log'),
            'level' => 200,
        ),
        'queue' => array(
            'path' => path('storage/logs/queue.log'),
            'level' => 200,
        ),
        'router' => array(
            'path' => path('storage/logs/router.log'),
            'level' => 200,
        ),
        'installer' => array(
            'path' => path('storage/logs/installer.log'),
            'level' => 200,
        ),
        'backup' => array(
            'path' => path('storage/logs/backup.log'),
            'level' => 200,
        ),
        'admin' => array(
            'path' => path('storage/logs/admin.log'),
            'level' => 200,
        ),
        'marketplace' => array(
            'path' => path('storage/logs/marketplace.log'),
            'level' => 200,
        ),
        'exceptions' => array(
            'path' => path('storage/logs/exceptions.log'),
            'level' => 200,
        ),
        'session' => array(
            'path' => path('storage/logs/session.log'),
            'level' => 200,
        ),
    ),
);
