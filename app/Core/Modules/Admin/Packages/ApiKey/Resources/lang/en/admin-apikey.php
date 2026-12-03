<?php

return [
    'title' => [
        'list' => 'API access',
        'description' => 'Keys that let your game servers, bots and scripts read and change site data. Sign-in to other sites with an account from this one is set up in “OAuth applications”.',
        'create' => 'Create API key',
        'edit' => 'Edit API key',
    ],
    'fields' => [
        'key' => [
            'label' => 'API Key',
            'placeholder' => 'Enter API key',
            'help' => 'This key will be used for API authentication',
        ],
        'name' => [
            'label' => 'Name',
            'placeholder' => 'Discord bot',
        ],
        'permissions' => [
            'label' => 'Rights for old integrations',
            'help' => 'Only for integrations written for the previous version of the API. Leave empty for anything new.',
        ],
        'scopes' => [
            'label' => 'REST API access',
            'help' => 'Pick exactly what this key may read, and what it may also write, per resource. Leave everything on “No access” to block the REST API.',
        ],
        'created_at' => 'Created At',
        'last_used_at' => 'Last Used At',
        'never' => 'Never',
        'status' => 'Status',
    ],
    'access' => [
        'label' => 'What the key may do',
        'read' => 'Read only',
        'full' => 'Full access',
        'custom' => 'Custom',
        'help' => '"Read only": the key sees data but changes nothing. "Full access": it can also change everything you can. "Custom": choose section by section.',
    ],
    'status' => [
        'active' => 'Key is active',
        'disabled' => 'Key is disabled',
    ],
    'scopes' => [
        'group_config' => 'Site settings',
        'sensitive_config' => 'Security settings (debug, CSRF, 2FA, payment checks)',
        'group_community' => 'Players and servers',
        'group_store' => 'Store',
        'group_site' => 'Pages, menu and modules',
        'group_actions' => 'Actions (method calls)',
        'bulk' => 'Set all:',
        'search_placeholder' => 'Search resources…',
        'empty' => 'No grantable resources.',
        'access' => [
            'none' => 'No access',
            'read' => 'Read',
            'write' => 'Read + write',
        ],
    ],
    'playground' => [
        'title' => 'API playground',
        'subtitle' => 'Try /api/v1 with a key',
        'key' => 'API key (Bearer)',
        'key_placeholder' => 'Paste an API key…',
        'key_help' => 'The full key is shown only once when created/regenerated. Requests run in your browser against this site.',
        'presets' => 'Preset',
        'body' => 'Request fields',
        'add_field' => 'Add field',
        'remove_field' => 'Remove field',
        'body_help' => 'Numbers and true/false are sent as numbers and booleans.',
        'send' => 'Send',
        'preset' => [
            'discovery' => 'Discovery',
            'resources' => 'List resources',
            'group_meta' => 'Meta',
            'group_config' => 'Settings',
            'group_data' => 'Data',
            'write' => ':title (write)',
            'list' => ':title (list)',
            'by_id' => ':title (by id)',
            'update' => ':title (update)',
        ],
    ],
    'buttons' => [
        'actions' => 'Actions',
        'add' => 'Create API key',
        'save' => 'Save',
        'edit' => 'Edit',
        'regenerate' => 'Regenerate',
        'delete' => 'Delete',
    ],
    'confirms' => [
        'disable_key' => 'Disable this key? Requests using it stop working immediately.',
        'delete_key' => 'Are you sure you want to delete this API key?',
        'regenerate_key' => 'The old API key will stop working. Regenerate this key?',
    ],
    'messages' => [
        'save_success' => 'API key saved.',
        'regenerate_success' => 'API key regenerated.',
        'key_not_found' => 'API key not found.',
        'enabled' => 'API key enabled.',
        'disabled' => 'API key disabled. Requests using it no longer pass.',
        'no_permissions' => 'Please select at least one permission.',
        'update_success' => 'API key updated.',
        'update_error' => 'Error updating API key: :message',
        'delete_success' => 'API key deleted.',
        'delete_error' => 'Error deleting API key: :message',
        'nothing_selected' => 'No API keys selected.',
        'name_taken' => 'An API key with this name already exists.',
        'bulk_deleted' => 'Deleted :done key(s), skipped :skipped.',
    ],

    'intro' => [
        'title' => 'How to call the API',
        'sub' => 'Requests go to the address below. The key travels in the Authorization header; what it may do is chosen when you create it.',
        'example' => 'Example request',
        'copy_base_url' => 'Copy base URL',
        'docs' => 'Documentation',
    ],

    'list' => [
        'title' => 'Keys',
        'facts' => ':total total  ·  :active in use  ·  :unused never used',
    ],

    'row' => [
        'created' => 'created :date',
        'last_used' => 'used :date',
        'never_used' => 'never used',
        'scopes' => 'REST: :count',
        'no_scopes' => 'REST closed',
        'legacy' => 'legacy API: :count',
    ],

    'stats' => [
        'total' => 'Total Keys',
        'active' => 'In Use',
        'unused' => 'Never Used',
    ],

    'empty' => [
        'title' => 'No API keys',
        'sub' => 'A key lets a bot or script work with the site. A game server connects with its own code on the server page.',
        'servers' => 'Connect server',
    ],

    'info_alert' => [
        'title' => 'API module required',
        'description' => 'API keys allow you to authenticate requests, but the API module must be installed from the marketplace for the API to work.',
        'install_module' => 'Install module',
        'documentation' => 'Documentation',
    ],

    'created_alert' => [
        'title' => 'Copy the API key now',
        'description' => 'The ":name" key is shown only once. After leaving this page, it can only be regenerated.',
    ],
];
