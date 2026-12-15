<?php

return [
    'title' => 'Menu & footer',
    'description' => 'What visitors see in the site header and at the bottom of every page',

    'tabs' => [
        'header' => 'Header menu',
        'footer' => 'Footer',
        'profile' => 'Profile overview',
    ],

    'tip' => 'Drag the handle up or down to reorder, and to the right to nest under the item above. One button at the bottom saves everything.',

    'zones' => [
        'nav' => [
            'title' => 'Menu items',
            'hint' => 'An item with nested items becomes a dropdown',
            'add' => 'Add item',
            'empty' => 'The header has no items yet',
            'empty_hint' => 'Add the first one, for example "Servers" linking to /servers.',
        ],
        'foot' => [
            'title' => 'Columns and links',
            'hint' => 'First level: column headings. Second level: the links in them',
            'add' => 'Add column',
            'empty' => 'The footer has no columns yet',
            'empty_hint' => 'Add a column such as "Documents", then links to your rules and terms inside it.',
        ],
        'socials' => [
            'title' => 'Social links',
            'hint' => 'Shown under the logo in the footer',
            'add' => 'Add social link',
            'empty' => 'No social links yet',
            'empty_hint' => 'Add Discord, Telegram or another network with an icon and a link.',
        ],
    ],

    'item' => [
        'title' => 'Title',
        'title_placeholder' => 'Item title',
        'column_placeholder' => 'Column heading',
        'url' => 'Link',
        'url_placeholder' => 'Link: /rules or https://…',
        'description' => 'Description',
        'description_placeholder' => 'A short line under the title in the dropdown',
        'audience' => 'Who sees it',
        'audience_all' => 'Everyone',
        'audience_guests' => 'Guests only',
        'audience_logged_in' => 'Signed-in only',
        'device' => 'Where',
        'device_all' => 'Everywhere',
        'device_desktop' => 'Desktop only',
        'device_mobile' => 'Phone only',
        'roles' => 'Only for roles',
        'roles_help' => 'If empty, everyone the options above allow sees it.',
        'new_tab' => 'Open in a new tab',
    ],

    'social' => [
        'name' => 'Name',
        'name_placeholder' => 'Discord',
        'url' => 'Link',
        'url_placeholder' => 'https://discord.gg/…',
    ],

    'chips' => [
        'new_tab' => 'New tab',
        'guests' => 'Guests',
        'logged_in' => 'Signed in',
        'desktop' => 'Desktop',
        'mobile' => 'Phone',
        'roles' => 'Roles: :count',
        'no_link' => 'No link',
    ],

    'menu' => [
        'settings' => 'Item settings',
        'add_child' => 'Add nested item',
        'add_link' => 'Add link to column',
        'duplicate' => 'Duplicate',
        'up' => 'Move up',
        'down' => 'Move down',
        'indent' => 'Nest under the item above',
        'outdent' => 'Move one level up',
        'delete_item' => 'Delete item',
        'delete' => 'Delete',
    ],

    'alerts' => [
        'draft_link_title' => 'A menu item leads to a draft',
        'draft_link_text' => '“:title” links to an unpublished page, so visitors get a 404 error. Publish the page or remove the item.',
        'draft_link_action' => 'Open page',
    ],

    'texts' => [
        'title' => 'Footer texts',
        'no_access' => 'The footer copyright and description are changed by an admin with access to site settings.',
    ],

    'preview' => [
        'title' => 'How it looks on the site',
        'nav_note' => 'hover or tap an item to open its dropdown',
        'foot_note' => 'updates while you edit',
        'more' => 'More',
        'untitled' => 'Untitled',
    ],

    'profile' => [
        'title' => 'Profile overview',
        'description' => 'Which blocks stand on the first tab of a profile, in what order and how wide',
        'columns' => 'Blocks per row',
        'columns_help' => 'For blocks without a width of their own',
        'board' => 'Blocks',
        'hint' => 'Drag the blocks or move them with the arrows. A row is always full: blocks stretch into the free space.',
        'narrow_note' => 'On a phone the blocks stack in one column. Widths only show on a wide screen.',
        'even' => 'Same width for all',
        'left' => 'Earlier',
        'right' => 'Later',
        'narrow' => 'Narrower',
        'wide' => 'Wider',
        'auto' => 'Block width in the row. Click to go back to the grid width',
        'full' => 'Full row',
        'hide' => 'Hide or show',
        'hidden' => 'Hidden',
        'empty' => 'No blocks yet',
        'empty_hint' => 'Blocks come with modules.',
        'saved' => 'Profile layout saved',
    ],

    'messages' => [
        'deleted' => 'Item deleted',
        'undo' => 'Undo',
        'saved' => 'Saved',
        'invalid' => 'Could not save: invalid data',
        'fix_errors' => 'Fix the highlighted fields',
    ],

    'errors' => [
        'title' => 'A title is required',
        'url' => 'A link starts with /, # or https://',
        'url_required' => 'A link is required',
        'icon' => 'Pick an icon',
    ],
];
