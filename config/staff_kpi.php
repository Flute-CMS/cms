<?php

return [
    // Length of a reporting period: week | month.
    'period' => 'week',
    // The day a week starts on: 1 = Monday … 7 = Sunday.
    'week_start' => 1,
    // The day of the month a monthly period starts on (1–28).
    'month_start' => 1,
    // true = a period per server, false = one report over every server.
    'per_server' => false,
    // Site roles whose holders are staff (role ids); empty = every role that grants any permission.
    'roles' => [],
    // Staff who joined less than this many days before the end are not rated.
    'newcomer_days' => 7,
    // A missed norm proposes a warning; a person still decides when the period is closed.
    'auto_warn' => true,
    // An admin sees their own numbers on their profile.
    'own_visible' => true,
    // Metric keys shown as columns of a period besides those the norms use; empty = time on servers only.
    'columns' => ['staff.play_seconds'],
    // Days before the end of a period when an admin behind the norm is told.
    'risk_days' => 2,
    // How long the live numbers of the current period are kept for the profile and the dashboard, seconds.
    'cache_seconds' => 300,
    // Site time of the daily tasks.
    'create_at' => '04:00',
    'risk_at' => '10:00',
    // The reason a warning carries; empty = the default text.
    'warn_reason' => '',
    'notify_result' => true,
    'notify_risk' => true,
    'notify_ready' => true,
];
