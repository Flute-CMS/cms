<?php

return [
    'title' => [
        'list' => 'Currencies',
        'edit' => 'Edit currency',
        'create' => 'Add currency',
        'description' => 'This page lists all system currencies',
        'main_info' => 'Main Information',
        'actions' => 'Actions',
        'actions_description' => 'Actions on the currency',
    ],

    'stats' => [
        'total' => 'Total currencies',
        'auto' => 'Automatic rate',
        'manual' => 'Manual rate',
    ],

    'tabs' => [
        'all' => 'All',
        'auto' => 'Automatic',
        'manual' => 'Manual',
    ],

    'fields' => [
        'name' => [
            'label' => 'Name',
            'placeholder' => 'Enter currency name',
        ],
        'code' => [
            'label' => 'Currency',
            'placeholder' => 'Enter currency code',
            'help' => 'What players pay in. Not in the list? Type its three-letter code.',
            'invalid' => 'A currency code is three Latin letters, for example USD.',
            'popover' => 'Three-letter code per ISO 4217. Used for payment gateway integration and automatic rate fetching.',
        ],
        'gateways' => [
            'label' => 'Payment methods',
            'help' => 'Where players can pay in this currency. If empty, the currency does not show up on the top-up page.',
        ],
        'minimum_value' => [
            'label' => 'Minimum top-up',
            'placeholder' => 'Enter minimum amount',
            'help' => 'Players cannot top up less than this. The most in one go is :max, <a href=":url">change it in Settings</a>.',
            'popover' => 'Users will not be able to top up less than this amount. Set to 0 if no limit is needed.',
        ],
        'rate' => [
            'label' => 'For 1 unit of the currency a player gets',
            'column' => 'Rate to :unit',
            'placeholder' => 'For example, 1',
            'help' => 'How many :unit a player gets for 1 unit of this currency. 1 = one to one.',
            'current' => 'Now 1 :code = :rate :unit · an item for 100 :unit costs :price :code. Changing the rate does not touch balances already credited.',
            'pair' => '1 :code = :rate :unit',
            'no_code' => 'unit',
            'help_auto' => 'Rate is updated automatically. Manual value will be overwritten on the next update.',
            'popover' => 'How many site balance units 1 unit of this currency buys.',
        ],
        'rate_mode' => [
            'label' => 'Rate',
            'popover' => 'Your own rate stays until you change it. The market rate updates itself every hour.',
            'manual' => 'I set it',
            'auto' => 'Market rate',
        ],
        'auto_rate' => [
            'badge' => 'auto',
        ],
        'anchor' => [
            'badge' => 'anchor',
            'hint' => 'Automatic rates are computed from this currency: it has a manual rate and the lowest one.',
            'help' => 'Anchor currency: :code (1 :code = :rate :unit).',
            'help_none' => 'Add at least one currency with a manual rate. Automatic rates are computed from it.',
        ],
        'rate_markup' => [
            'label' => 'Rate markup',
            'placeholder' => '0',
            'help' => 'The player gets this many percent fewer :unit than at the market rate. 0 = no markup.',
            'popover' => 'For example, at market 1 USD = 90 :unit; with a 5% markup the player gets 85.71 :unit.',
        ],
        'preset_amounts' => [
            'label' => 'Quick amounts',
            'placeholder' => '100, 500, 1000, 5000',
            'help' => 'Buttons with ready amounts on the top-up page. Not in the list? Type your own. If empty, there are no buttons.',
            'popover' => 'These amounts are shown as quick-select buttons on the top-up page. Leave empty if not needed.',
        ],
        'enabled' => [
            'label' => 'Enabled',
            'help' => 'An enabled currency is available for use in the system',
        ],
        'created_at' => 'Created At',
        'updated_at' => 'Updated At',
    ],

    'status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'default' => 'Default',
    ],

    'buttons' => [
        'add' => 'Add currency',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'delete' => 'Delete',
        'edit' => 'Edit',
        'actions' => 'Actions',
        'update_rates' => 'Update rates',
        'update_rates_hint' => 'Currencies on the market rate get a fresh one from open.er-api.com. Rates you set yourself stay as they are.',
    ],

    'messages' => [
        'currency_not_found' => 'Currency not found.',
        'currency_in_use' => 'The currency has invoices and cannot be deleted. Unbind its gateways instead.',
        'save_success' => 'Currency saved.',
        'code_exists' => 'This currency already exists.',
        'delete_success' => 'Currency deleted.',
        'update_rates_success' => 'Currency rates updated.',
        'default_currency_delete' => 'Cannot delete the default currency.',
        'no_permission' => [
            'manage' => 'You do not have permission to manage currencies.',
            'delete' => 'You do not have permission to delete currencies.',
        ],
        'invalid_payment_gateways' => 'One or more selected payment gateways are invalid.',
        'no_auto_currencies' => 'No currencies with automatic rate enabled.',
        'rates_fetch_error' => 'Failed to fetch exchange rates. Check API availability.',
        'code_invoiced' => 'Invoices already use this currency, so its code cannot change.',
        'anchor_changed' => 'Market rates are now counted from :code.',
        'rates_updated' => 'Rates updated for :count currency(ies).',
    ],

    'empty' => [
        'title' => 'No currencies yet',
        'sub' => 'Add the currency players pay in (for example, USD) and set how many :unit 1 unit buys.',
    ],

    'setup' => [
        'unbound_title' => 'Players can\'t top up right now',
        'unbound_text' => 'No currency is linked to an enabled payment method. Open the method and pick its currencies.',
        'bind' => 'Link currencies',
        'first_title' => 'The top-up window has no payment methods',
        'first_text' => 'Currency choice is off, so the window shows only :code, and :code has no payment methods. Turn the choice on or link a method to :code.',
        'first_button' => 'Turn on choice',
        'no_anchor_title' => 'Market rates have nothing to count from',
        'no_anchor' => 'Every rate follows the market. Give one currency a fixed rate and the others are counted from it.',
    ],

    'confirms' => [
        'delete_currency' => 'Are you sure you want to delete this currency? This action cannot be undone.',
        'set_default' => 'Are you sure you want to set this currency as default? All rates will be recalculated.',
        'update_rates' => 'Update rates for all currencies with automatic rate enabled?',
    ],
];
