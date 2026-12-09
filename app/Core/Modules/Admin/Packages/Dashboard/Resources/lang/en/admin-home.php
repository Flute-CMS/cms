<?php

return [
    'title' => 'Dashboard',
    'description' => 'Everything worth a look, and one-click actions.',

    'hero' => [
        'morning' => 'Good morning',
        'afternoon' => 'Good afternoon',
        'evening' => 'Good evening',
        'night' => 'Good night',
        'named' => ':greeting, :name',
    ],

    'status' => [
        'section' => 'Overview',
        'overview' => 'Overview',
        'vs_yesterday' => 'vs yesterday',
        'vs_week' => 'vs last 7 days',
        'per_day' => 'Per day, last 14 days',
        'per_week' => 'Per day, last 7 days',
        'on_site' => 'On the site now',
        'revenue_today' => 'Revenue, last 24 h',
        'signups_today' => 'New players, last 24 h',
    ],

    'attention' => [
        'more' => 'Show :count more',
        'less' => 'Show less',
        'section' => 'Needs attention',
        'title' => 'Needs attention',
        'clear' => 'No new errors, offline servers or payment disputes.',
        'clear_title' => 'All clear',
        'badge_high' => 'Important',
        'badge_normal' => 'Note',
        'action_hint' => 'Open to review and fix',
    ],

    'actions' => [
        'section' => 'Quick actions',
        'users' => 'Manage users',
        'users_desc' => 'Search, edit roles and moderate community members.',
        'settings' => 'Site settings',
        'settings_desc' => 'Branding, mail, auth providers and localization.',
        'servers' => 'Servers',
        'servers_desc' => 'Connect game servers for online stats and monitoring.',
        'currency' => 'Currencies',
        'currency_desc' => 'Configure currencies before wiring up payments.',
        'open' => 'Open',
    ],

    'feed' => [
        'section' => 'Recent activity',
        'title' => 'Latest registrations',
        'empty' => 'No recent activity.',
        'registered' => 'joined the community',
        'chip' => 'Users',
        'blocked' => 'was blocked (:by)',
        'chip_bans' => 'Bans',
        'paid' => 'paid :amount',
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'all' => 'All activity',
        'chip_payments' => 'Payments',
    ],

    'servers' => [
        'title' => 'Game servers',
        'summary' => 'Online: :online of :total · players: :players',
        'offline' => 'Not responding',
        'all' => 'All servers',
        'players_online' => 'Players on servers',
        'players_hint' => 'right now',
        'up' => 'Servers online',
        'offline_n' => 'not responding: :n',
    ],

    'setup' => [
        'title' => 'Community setup',
        'lead' => 'Each step ticks itself off as soon as it is done.',
        'progress' => 'Setup: :done of :total',
        'next' => 'Next',
        'minutes' => '~:n min',
        'start' => 'Set up',
        'done' => 'Done',
        'dismiss' => 'Hide checklist',
        'dismiss_confirm' => 'Hide the setup checklist? Every step stays available in its own section.',
        'dismissed' => 'Checklist hidden.',
        'steps' => [
            'brand' => ['title' => 'Name & logo', 'desc' => 'Give the site your community name and upload a logo.'],
            'brand_logo' => ['title' => 'Logo', 'desc' => 'The name is set. Upload your own logo.'],
            'brand_name' => ['title' => 'Site name', 'desc' => 'The logo is in place. Add your community name.'],
            'key' => [
                'title' => 'Connect your Flute key',
                'desc' => 'Updates, the marketplace and Flute AI need the key.',
            ],
            'server' => [
                'title' => 'Add a game server',
                'desc' => 'Show live online and let players jump in from the site.',
            ],
            'delivery' => [
                'title' => 'Link the server to the site',
                'desc' => 'Install the GameLink plugin on the server: without it purchases never reach the player. Open the server → Plugins.',
            ],
            'speed' => [
                'title' => 'Speed up the site',
                'desc' => 'The server check found what slows pages down: OPcache, the cache, compression, HTTP/2. What to change and the config lines are in “About the system”.',
            ],
            'performance' => [
                'title' => 'Turn on performance mode',
                'desc' => 'The site keeps ready pages for guests and the results of slow work, so pages open faster. The switch is in the platform settings.',
            ],
            'payments' => [
                'title' => 'Connect payments',
                'desc' => 'Connect a payment provider and a currency so players can top up and buy.',
            ],
            'studio' => [
                'title' => 'Style the site in Studio',
                'desc' => 'Colours, sections and texts right on the live site.',
            ],
            'roles' => [
                'title' => 'Create roles',
                'desc' => 'Add staff or VIP roles beyond the default admin and user.',
            ],
            'menu' => ['title' => 'Set up the menu', 'desc' => 'Add the links players need to the header and footer.'],
            'login' => [
                'title' => 'Turn on a login provider',
                'desc' => 'Let players sign in with Steam, Discord or Telegram.',
            ],
        ],
    ],
];
