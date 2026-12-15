<?php

return [
    'search_pages' => 'Search Pages',
    'title' => [
        'list' => 'Pages',
        'edit' => 'Edit Page',
        'create' => 'Add page',
        'description' => 'Your pages on the site: rules, about, how to donate. The design is changed in Studio',
        'permissions' => 'Permissions',
    ],

    'tabs' => [
        'pages' => 'Pages',
        'legal' => 'Legal documents',
    ],

    'fields' => [
        'content' => [
            'label' => 'Text',
            'toggle' => 'Add text now',
            'help' => 'You can leave it empty: the page opens in Studio, where you build it from blocks.',
        ],
        'in_menu' => [
            'label' => 'Show in the site menu',
            'help' => 'The link goes to the end of the top menu. Change the order in "Menu and footer".',
        ],
        'route' => [
            'label' => 'Page address',
            'placeholder' => '/about',
            'help' => 'The part of the address after the site name: letters, digits and hyphens, e.g. /about',
            'help_new' => 'The part of the address after the site name, e.g. /about. Leave it empty to make it from the title',
        ],
        'title' => [
            'label' => 'Title',
            'placeholder' => 'Enter page title',
        ],
        'description' => [
            'label' => 'Description',
            'placeholder' => 'Enter page description',
            'help' => 'Meta description for search engines',
        ],
        'keywords' => [
            'label' => 'Keywords',
            'placeholder' => 'Type a word and press Enter',
        ],
        'robots' => [
            'label' => 'Search engines',
            'placeholder' => 'index, follow',
            'inherit' => 'Same as the site',
            'help' => 'Whether Google and other search engines may show this page',
        ],
        'og_image' => [
            'label' => 'Picture for social networks',
            'placeholder' => 'Enter image URL',
            'help' => 'Shown when a link to the page is shared in messengers and social networks',
        ],
        'visible_only_for_logged_in' => [
            'label' => 'Only for logged-in users',
            'help' => 'A guest is asked to sign in first.',
        ],
        'visible_only_for_guests' => [
            'label' => 'Only for guests',
            'help' => 'Signed-in users cannot open this page. Good for pages like “Create an account”.',
        ],
        'updated_at' => 'Last change',
        'status' => 'Visibility',
    ],

    'status' => [
        'public' => 'Public',
        'draft' => 'Draft',
        'members' => 'Members only',
        'guests' => 'Guests only',
        'section' => 'Title only',
        'section_hint' => 'A built-in section opens at this address. This record only changes the tab title and the search description.',
    ],

    'permissions' => [
        'help' => 'Only users with one of these permissions see the page. If empty, there is no extra restriction.',
    ],

    'blocks' => [
        'delete' => [
            'confirm' => 'Are you sure you want to delete this block?',
        ],
    ],

    'buttons' => [
        'open_on_site' => 'Open on site',
        'add_to_menu' => 'Add to menu',
        'add_page' => 'Add page',
        'create' => 'Add page',
        'edit' => 'Edit',
        'settings' => 'Settings',
        'open' => 'Open',
        'design' => 'Design',
        'save' => 'Save',
        'delete' => 'Delete',
    ],

    'messages' => [
        'route_routed' => ':route is already a section. Press again to change only its title and description.',
        'route_changed' => 'Page address changed. Add a redirect so old links lead to the new address.',
        'page_not_found' => 'Page not found.',
        'block_not_found' => 'Block not found.',
        'delete_success' => 'Page deleted.',
        'block_delete_success' => 'Block deleted.',
        'page_updated' => 'Page updated.',
        'page_created' => 'Page created.',
        'page_published' => 'Page published.',
        'settings_created' => 'Record created. Fill in the description and access.',
        'no_studio_access' => 'You have no right to change the site in Studio. Ask the owner for it.',
        'route_one_word' => 'The address of a new page is one word in Latin letters, e.g. /about.',
        'content_refused' => 'The text could not be saved. Remove the pasted code and try again.',
        'delete_refused' => 'The page could not be deleted. Refresh the list and try again.',
        'route_exists' => 'A page with this address already exists.',
        'route_reserved' => 'This address is reserved for the admin panel, the API or a built-in page. Pick another one.',
        'route_required' => 'Enter the page address in Latin letters, e.g. /about.',
        'invalid_route' => 'The address may contain only Latin letters, digits, hyphens and “/”, e.g. /about.',
    ],

    'more' => [
        'seo' => 'Search engines (SEO)',
        'seo_filled' => ':filled of :total filled',
        'access' => 'Who can see this page',
        'blocks' => 'Widget blocks (legacy)',
        'blocks_hint' => 'Blocks from the old page builder. The page is edited in Studio: click its row in the list. Here you can only remove a block.',
    ],

    'empty' => [
        'title' => 'No pages yet',
        'sub' => 'A page is your own address on the site: rules, about, how to donate. Create one, then fill it visually in Studio.',
        'docs' => 'How pages work',
    ],

    'confirms' => [
        'delete_page' => 'Delete this page? It cannot be restored. Its link leaves the site menu too.',
    ],

    'legal' => [
        'no_email_title' => 'No contact email in the documents',
        'no_email_text' => 'The documents show an email for inquiries, but none is set. Visitors will see a blank space instead.',
        'no_email_action' => 'Set email',
        'title' => 'Legal documents',
        'description' => 'Terms, privacy policy, public offer and rules, each at its own address and linked from the site footer',
        'slug' => 'Page address',
        'slug_help' => 'The document currently opens at :url',
        'slug_invalid' => 'Latin letters, digits, "-" and "_", up to 64 characters; system addresses are taken',
        'slug_taken' => 'Another document already uses this address',
        'content' => 'Text',
        'content_required' => 'Text cannot be empty. Use "Restore template" to bring the template back',
        'content_too_long' => 'Text is too long',
        'from_template' => 'Standard template. It follows engine updates until you edit the text. It is a starting point, not legal advice: review it for your project.',
        'customized' => 'Edited by you, so the template no longer applies. "Restore template" brings the standard text back.',
        'save' => 'Save',
        'saved' => 'Document saved',
        'reset' => 'Restore template',
        'reset_confirm' => 'Replace your text with the standard template? Your changes will be lost.',
        'reset_done' => 'Template restored',
        'open' => 'Open on site',
        'vars' => [
            'site_name' => 'Site name',
            'site_url' => 'Site address',
            'company' => 'Company or full name',
            'contact_email' => 'Contact e-mail',
        ],
        'vars_help' => [
            'site_name' => 'Settings → General',
            'site_url' => 'Settings → General',
            'company' => 'Settings → Documents & cookies; empty = site name',
            'contact_email' => 'Settings → Documents & cookies; empty = mail sender address',
        ],
    ],
];
