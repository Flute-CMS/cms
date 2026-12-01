<?php

declare(strict_types = 1);

/**
 * Keys are FLAT on purpose: `admin` is both a permission and the prefix of `admin.roles`.
 */
return [
    'admin.boss' => 'Full super-administrator access: bypasses every other permission and record guard. Grant with extreme care.',
    'admin' => 'Access the admin panel. Prerequisite for every other admin capability.',
    'admin.ai' => 'Use the built-in AI panel and inline writing assistance across the admin.',
    'admin.stats' => 'View site statistics and analytics dashboards.',
    'admin.system' => 'View and change core system settings.',
    'admin.servers' => 'Manage game servers, their connections and server groups.',
    'admin.navigation' => 'Edit the site navigation menus.',
    'admin.footer' => 'Edit the site footer blocks and links.',
    'admin.gateways' => 'Configure payment gateways.',
    'admin.modules' => 'Install, enable, disable and configure modules.',
    'admin.payments' => 'View and manage payments and transactions.',
    'admin.permissions' => 'View the permission catalog.',
    'admin.search' => 'Use the admin global search.',
    'admin.templates' => 'Manage notification and content templates.',
    'admin.themes' => 'Install and switch site themes.',
    'admin.update' => 'Check for and apply system updates.',
    'admin.roles' => 'Create, edit, reorder and delete roles and their permissions.',
    'admin.users' => 'Manage user accounts (edit, ban, assign roles).',
    'admin.users.view' => 'View user accounts and profiles without editing them.',
    'admin.pages' => 'Create and edit static content pages.',
    'admin.socials' => 'Configure social network integrations.',
    'admin.notifications' => 'Manage and broadcast notifications.',
    'admin.translate' => 'Edit interface translations.',
    'admin.currency' => 'Manage currencies and exchange rates.',
    'admin.redirects' => 'Manage URL redirects.',
    'admin.journal' => 'View the audit and activity journal.',
    'admin.journal.view_all' => 'View journal entries for every actor, not only your own actions.',
];
