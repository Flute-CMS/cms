<?php

return [
    'title' => 'Navigation',
    'description' => 'This page lists all navigation items created in Flute',
    'reorder_hint' => 'Drag items by the grip to reorder them, or drop one onto another to nest it (up to three levels). You can also use the up/down arrows. Changes save automatically.',
    'preview' => [
        'title' => 'Navbar preview',
    ],
    'table' => [
        'title' => 'Title',
        'actions' => 'Actions',
    ],
    'buttons' => [
        'create' => 'Create Item',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Parent item',
            'help' => 'Nest this item under another. Leave empty for a top-level item.',
            'none' => 'No parent (top level)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Create Navigation Item',
            'edit_title' => 'Edit Navigation Item',
            'fields' => [
                'title' => [
                    'label' => 'Title',
                    'placeholder' => 'Enter item title',
                    'help' => 'Navigation item title',
                ],
                'description' => [
                    'label' => 'Description',
                    'placeholder' => 'Enter item description (optional)',
                    'help' => 'Optional description for the navigation item',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Enter URL (e.g., /home)',
                    'help' => 'Link address. Leave empty if item has children.',
                ],
                'new_tab' => [
                    'label' => 'Open in new tab',
                    'help' => 'Works only if URL is set',
                ],
                'icon' => [
                    'label' => 'Icon',
                    'placeholder' => 'Enter icon (e.g., sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Visibility',
                    'help' => 'Who can see this navigation item',
                    'options' => [
                        'all' => 'All',
                        'guests' => 'Guests only',
                        'logged_in' => 'Logged in only',
                    ],
                ],
                'visibility' => [
                    'label' => 'Display Type',
                    'help' => 'Where this item will be displayed',
                    'options' => [
                        'all' => 'All',
                        'desktop' => 'Desktop only',
                        'mobile' => 'Mobile only',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Roles',
                'help' => 'Which roles can see this item. If none selected, visible to all users',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Are you sure you want to delete this navigation item?',
    ],
    'messages' => [
        'url_invalid' => 'A link starts with /, # or https://',
        'invalid_sort_data' => 'Invalid sort data.',
        'item_created' => 'Navigation item created.',
        'item_updated' => 'Navigation item updated.',
        'item_deleted' => 'Navigation item deleted.',
        'item_not_found' => 'Navigation item not found.',
        'item_has_children' => 'Cannot delete item with child elements.',
        'reordered' => 'Navigation order updated.',
        'parent_locked' => 'This item is inside a menu item for a higher role. Only someone of that rank can move it out.',
        'delete_locked' => 'Saved. Items for a higher role were kept: :items. Only someone of that rank can delete them.',
        'too_deep' => 'Not saved. “:item” holds items for a higher role, and in this spot they would be more than :levels levels deep. Put “:item” higher.',
    ],
    'empty' => [
        'title' => 'No navigation items',
        'sub' => 'Create items to build the site navigation',
    ],
];
