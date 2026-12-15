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
        'reveal' => [
            'title' => 'Copy the app secret now',
            'text' => 'The secret for ":name" (ID :client_id) is shown only once. If you lose it, you can only issue a new one.',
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
                'help' => 'Where the player returns after signing in. The app\'s developer gives you the address: paste it and press Enter.',
            ],
            'confidential' => [
                'label' => 'Kind of application',
                'server' => 'Site or bot on a server',
                'public' => 'Browser or mobile app',
                'help' => 'A server app gets a secret. Browser and mobile apps work without one.',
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
            'test' => 'Send a test',
            'pause' => 'Pause',
            'resume' => 'Resume',
            'rotate' => 'Replace signing key',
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
            'rotate' => 'Replace the signing key? The old one stops working at once, so update your service.',
        ],
        'reveal' => [
            'title' => 'Copy the signing key now',
            'text' => 'The key for :url is shown only once. Your service uses it to check that a request came from this site.',
        ],
        'stats' => [
            'total' => 'Addresses',
            'active' => 'Active',
            'paused' => 'Paused',
        ],
        'status' => [
            'active' => 'Active',
            'paused' => 'Paused',
            'failing' => 'Failing',
            'failing_hint' => 'Failed deliveries in a row: :count. A successful one resets the counter.',
        ],
        'groups' => [
            'everything' => 'Whole feed',
            'players' => 'Players',
            'payments' => 'Payments and purchases',
            'moderation' => 'Moderation and comments',
        ],
        'failures_count' => ':count failure|:count failures',
        'http' => [
            'no_response' => 'no response',
            '2xx' => 'accepted',
            '3xx' => 'redirect, webhooks do not follow it',
            '4xx' => 'the address rejected the request',
            '5xx' => 'error on the receiving side',
            '401' => 'authorization required',
            '403' => 'access denied',
            '404' => 'address not found, check the URL',
            '405' => 'the address rejects these requests, check the URL',
            '410' => 'address removed',
            '413' => 'message too large',
            '429' => 'too many requests',
        ],
        'http_short' => [
            'ok' => 'Accepted',
            'redirect' => 'Redirect',
            'rejected' => 'Rejected',
            'server_error' => 'Server error',
            'no_response' => 'No response',
        ],
        'events' => [
            'all' => 'Every event, including future ones',
            'webhook_test' => 'Webhook test',
            'user_registered' => 'A new player registered',
            'user_updated' => 'A player changed their profile',
            'payment_completed' => 'A payment went through',
            'payment_refunded' => 'A payment was refunded, in full or in part',
            'payment_dispute_opened' => 'A player disputed a payment with their bank',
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
                'help_json' => 'Events arrive here as JSON. The secret key for checking them is shown once after saving.',
                'help_json_edit' => 'Events arrive here as JSON. The signing key was shown when the webhook was created; issue a new one from the row menu with “Replace signing key”.',
                'help_discord' => 'Create a webhook in Discord (channel settings → Integrations → Webhooks) and paste its address here. The site will post ready messages to that channel.',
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
            'state' => ['label' => 'State'],
            'failures' => ['label' => 'Failures'],
            'last_status' => ['label' => 'Last status'],
            'created_at' => ['label' => 'Created'],
        ],
        'messages' => [
            'url_private' => 'The address must be reachable from the internet. Local and non-existent addresses will not work.',
            'url_https' => 'Enter a full address that starts with https://',
            'discord_url' => 'A Discord webhook address looks like https://discord.com/api/webhooks/… Copy it from the channel settings: Integrations → Webhooks.',
            'created_unsigned' => 'Webhook added.',
            'events_required' => 'Select at least one event.',
            'created' => 'Webhook added. Copy the secret key now, it is shown only once.',
            'updated' => 'Webhook updated.',
            'secret_rotated' => 'Signing key replaced. Copy it now, it is shown only once.',
            'deleted' => 'Webhook deleted.',
            'not_found' => 'Webhook not found.',
            'resumed' => 'Webhook resumed.',
            'paused' => 'Webhook paused.',
            'test_ok' => 'The test event arrived, the address answered :status.',
            'test_failed' => 'The test event did not arrive: :reason',
        ],
    ],
];
