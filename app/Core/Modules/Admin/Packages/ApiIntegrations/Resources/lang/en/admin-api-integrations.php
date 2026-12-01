<?php

return [
    'buttons' => [
        'edit' => 'Edit',
        'delete' => 'Delete',
    ],

    'messages' => [
        'nothing_selected' => 'Nothing selected',
    ],

    'oauth' => [
        'title' => [
            'list' => 'OAuth applications',
            'description' => 'Other sites and apps where players can sign in with their account from this site.',
            'create' => 'Register application',
            'edit' => 'Edit application',
        ],
        'empty' => 'No OAuth applications yet',
        'empty_hint' => 'Register an app to let another site or bot sign your players in with their account here.',
        'buttons' => [
            'add' => 'Register application',
            'regenerate' => 'Replace secret',
        ],
        'confirms' => [
            'regenerate' => 'Replace the secret of this application? The old one stops working immediately.',
            'delete' => 'Delete this application? Players will no longer be able to sign in through it.',
        ],
        'stats' => [
            'total' => 'Applications',
            'confidential' => 'Server apps',
            'public' => 'Browser and mobile apps',
        ],
        'type' => [
            'confidential' => 'Server app',
            'public' => 'Browser or mobile app',
        ],
        'grants' => [
            'authorization_code' => 'Sign players in',
            'refresh_token' => 'Keep them signed in',
            'client_credentials' => 'Work on its own, without a player',
        ],
        'scopes' => [
            'openid' => 'Know who signed in',
            'profile' => 'See the name and avatar',
            'email' => 'See the e-mail address',
        ],
        'fields' => [
            'name' => [
                'label' => 'Application name',
                'placeholder' => 'Clan site',
                'help' => 'Players see this name when the app asks to sign them in.',
            ],
            'client_id' => ['label' => 'Application ID'],
            'type' => ['label' => 'Kind'],
            'scopes' => [
                'label' => 'What the app may access',
                'help' => 'The player sees this list and agrees to it when signing in.',
            ],
            'grants' => [
                'label' => 'What the app may do with sign-in',
                'help' => 'Change only if the app\'s developer asks. Working without a player is for server apps only.',
            ],
            'redirect_uris' => [
                'label' => 'Return addresses',
                'help' => 'Where the player lands after signing in. The app\'s developer gives them to you. Type an address and press Enter; sign-in to any other address is refused.',
            ],
            'confidential' => [
                'label' => 'Kind of application',
                'server' => 'Site or bot on a server',
                'public' => 'Browser or mobile app',
                'help' => 'A site or bot on a server gets a secret password, shown once after saving. A browser or mobile app cannot keep a secret, so it gets none.',
            ],
            'created_at' => ['label' => 'Created'],
        ],
        'messages' => [
            'redirect_required' => 'Add at least one return address, starting with https://.',
            'created' => 'Application registered. Copy the secret now, it is shown only once.',
            'created_public' => 'Application registered.',
            'updated' => 'Application updated.',
            'deleted' => 'Application deleted.',
            'not_found' => 'Application not found.',
            'secret_rotated' => 'Secret replaced. Copy it now, it is shown only once.',
            'public_no_secret' => 'Browser and mobile apps have no secret to replace.',
        ],
    ],

    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'The site tells another service when something happens here (a payment, a new player), so it can react: post to Discord, give out a reward.',
            'create' => 'Add webhook',
            'edit' => 'Edit webhook',
        ],
        'empty' => 'No webhooks yet',
        'empty_hint' => 'Add an address and choose which events to report to it.',
        'buttons' => [
            'add' => 'Add webhook',
            'pause' => 'Pause',
            'resume' => 'Resume',
        ],
        'alerts' => [
            'stopped' => 'A webhook stopped after failures',
            'stopped_text' => 'The address failed :count times in a row, so the site stopped sending to it. Check the address and resume the webhook.',
            'queue_off' => 'Webhooks aren\'t going out',
            'queue_off_text' => 'The task queue isn\'t running, so events are piling up. Check the scheduler in diagnostics.',
            'queue_check' => 'Open scheduler',
        ],
        'confirms' => [
            'delete' => 'Delete this webhook? It stops receiving events immediately.',
        ],
        'stats' => [
            'total' => 'Addresses',
            'active' => 'Active',
            'paused' => 'Paused',
        ],
        'status' => [
            'active' => 'Active',
            'paused' => 'Paused',
        ],
        'events' => [
            'all' => 'Every event, including future ones',
            'user_registered' => 'A new player registered',
            'user_updated' => 'A player changed their profile',
            'payment_completed' => 'A payment went through',
            'payment_refunded' => 'A payment was refunded, in full or in part',
            'payment_dispute_opened' => 'The payer disputed a payment with their bank',
            'payment_dispute_resolved' => 'A payment dispute was resolved',
            'moderation_item_arrived' => 'A new record arrived in a moderation queue',
            'comment_published' => 'A comment became visible to everyone',
            'player_linked' => 'A game account was linked to a site account',
            'player_unlinked' => 'A game account was unlinked from a site account',
            'purchase_completed' => 'Something was bought for the site balance',
            'purchase_refunded' => 'The money of a balance purchase was returned',
        ],
        'formats' => [
            'json' => 'My own service',
            'discord' => 'Discord channel',
        ],
        'fields' => [
            'url' => [
                'label' => 'Address',
                'help_json' => 'An https:// address of your service. The site sends the event details there as JSON. After saving you get a secret key once: your service uses it to check that a message really came from this site.',
                'help_discord' => 'Copy it in Discord: channel settings → Integrations → Webhooks. The site will post a ready message to that channel.',
            ],
            'format' => [
                'label' => 'Where to report',
            ],
            'events' => [
                'label' => 'Events',
                'help' => 'What to report to this address.',
            ],
            'active' => [
                'label' => 'Active',
                'help' => 'Turn off to stop reporting for a while without deleting the webhook.',
            ],
            'failures' => ['label' => 'Failures'],
            'last_status' => ['label' => 'Last status'],
            'created_at' => ['label' => 'Created'],
        ],
        'messages' => [
            'discord_url' => 'A Discord webhook address looks like https://discord.com/api/webhooks/… Copy it from the channel settings: Integrations → Webhooks.',
            'created_unsigned' => 'Webhook added.',
            'events_required' => 'Select at least one event.',
            'created' => 'Webhook added. Copy the secret key now, it is shown only once.',
            'updated' => 'Webhook updated.',
            'deleted' => 'Webhook deleted.',
            'not_found' => 'Webhook not found.',
            'resumed' => 'Webhook resumed.',
            'paused' => 'Webhook paused.',
        ],
    ],
];
