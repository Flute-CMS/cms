<?php

return [
    'title' => 'Redirects',
    'description' => 'A page moved or was renamed? Send visitors and search engines from the old address to the new one.',

    'fields' => [
        'status_code' => [
            'label' => 'For how long',
            'temporary' => 'Temporary',
            'permanent' => 'Permanent',
            'help' => 'Permanent tells search engines the page moved for good and passes its ranking on. Temporary is for when you plan to switch back.',
        ],
        'conditions_toggle' => 'Only in some cases (conditions)',
        'from_url' => [
            'label' => 'Old address',
            'placeholder' => '/old-page',
            'help' => 'A path on this site, e.g. /old-page',
        ],
        'to_url' => [
            'label' => 'New address',
            'placeholder' => '/new-page',
            'help' => 'A path on this site or a full external address',
        ],
        'conditions' => [
            'label' => 'Conditions',
        ],
        'condition_type' => [
            'label' => 'Type',
        ],
        'condition_operator' => [
            'label' => 'Operator',
        ],
        'condition_value' => [
            'label' => 'Value',
            'placeholder' => 'Value to compare',
        ],
        'condition_name' => [
            'label' => 'Name',
            'placeholder' => 'Header / cookie / parameter',
        ],
    ],

    'condition_types' => [
        'ip' => 'IP address',
        'cookie' => 'Cookie',
        'referer' => 'Referer',
        'request_method' => 'HTTP method',
        'user_agent' => 'User agent',
        'header' => 'HTTP header',
        'lang' => 'Language',
        'query' => 'Query parameter',
    ],

    'operators' => [
        'equals' => 'Equals',
        'not_equals' => 'Not equals',
        'contains' => 'Contains',
        'not_contains' => 'Not contains',
    ],

    'conditions' => [
        'help' => 'The redirect fires when any group matches. Every condition needs a value.',
        'empty' => 'No conditions, so the redirect always fires.',
        'group_title' => 'All of these must match',
        'always' => 'Always',
        'and' => 'and',
        'or' => 'or',
        'groups' => ':count groups',
    ],

    'buttons' => [
        'add' => 'Add redirect',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'add_condition_group' => 'Add condition group',
        'add_condition' => 'Add condition',
        'remove_condition' => 'Remove condition',
        'remove_group' => 'Remove group',
        'clear_cache' => 'Clear cache',
    ],

    'messages' => [
        'save_success' => 'Redirect saved.',
        'target_missing_confirm' => 'Nothing is at this address, so visitors get a 404 error. Press again to save anyway.',
        'target_draft_confirm' => 'This page is still a draft, so guests get a 404 error. Press again to save anyway.',
        'update_success' => 'Redirect updated.',
        'delete_success' => 'Redirect deleted.',
        'not_found' => 'Redirect not found.',
        'cache_cleared' => 'Redirects cache cleared.',
        'from_url_required' => 'Enter the old address.',
        'to_url_required' => 'Enter the new address.',
        'url_spaces' => 'An address cannot contain spaces.',
        'same_urls' => 'The old and the new address cannot be the same.',
        'condition_incomplete' => 'Fill in the value for every condition, or remove the unused rows.',
        'condition_value_invalid' => '“:value” is not a valid value for “:type”.',
        'condition_contradiction' => '“:type” cannot be both “:first” and “:second” in the same group.',
    ],

    'tabs' => [
        'conditional' => 'With conditions',
        'always' => 'Unconditional',
        'issues' => 'Needs attention',
    ],

    'status' => [
        'ok' => 'Active',
        'relative' => 'Path is not rooted',
        'relative_help' => 'The address is compared literally, so a path without a leading slash never matches.',
        'self' => 'Points to itself',
        'self_help' => 'Source and target are the same address, which loops the browser.',
        'duplicate' => 'Never runs',
        'duplicate_help' => 'An earlier rule on the same address fires unconditionally, so this one is never reached.',
        'loop' => 'Redirect loop',
        'loop_help' => 'Following the target leads back to this address.',
        'shadow' => 'Overrides a page',
        'shadow_help' => 'A real page lives at this address; the redirect replaces it for regular visits.',
        'target_missing' => 'Points to a missing page',
        'target_missing_help' => 'There is no page at the new address, so visitors get a 404 error.',
        'target_draft' => 'Points to a draft',
        'target_draft_help' => 'The page at the new address is not published yet, so guests get a 404 error. Publish it and the redirect starts working.',
    ],

    'empty' => [
        'title' => 'No redirects yet',
        'sub' => 'Moved or renamed a page? A redirect sends visitors and search engines from the old address to the new one.',
        'docs' => 'How redirects work',
    ],

    'confirms' => [
        'delete' => 'Delete this redirect? It cannot be restored.',
        'delete_one' => 'Delete the redirect :from → :to? It cannot be restored.',
    ],

    'table' => [
        'rule' => 'Rule',
        'conditions' => 'Conditions',
        'status' => 'Status',
    ],

    'modal' => [
        'create_title' => 'Create redirect',
        'edit_title' => 'Edit redirect',
    ],
];
