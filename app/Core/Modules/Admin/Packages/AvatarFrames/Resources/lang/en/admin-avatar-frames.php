<?php

return [
    'title' => [
        'list' => 'Avatar frames',
        'description' => 'Decorative overlays users can equip around their avatar.',
        'create' => 'Add frame',
        'edit' => 'Edit frame',
    ],
    'kinds' => [
        'packs_tab' => 'Packs',
        'frame' => [
            'tab' => 'Avatar frames',
            'title' => 'Avatar frames',
            'description' => 'Decorative overlays users can equip around their avatar.',
            'create' => 'Add frame',
            'edit' => 'Edit frame',
            'image_help' => 'A transparent-centre PNG that decorates the edge of the avatar.',
        ],
        'profile_frame' => [
            'tab' => 'Profile frames',
            'title' => 'Profile frames',
            'description' => 'Decoration around the whole profile card; it overhangs the card edges.',
            'create' => 'Add profile frame',
            'edit' => 'Edit profile frame',
            'image_help' => 'A square transparent-centre PNG/WebP/SVG, sliced 3×3: corners never scale and edge middles repeat, so it fits a card of any height. Keep the art in the outer third of each side.',
        ],
        'effect' => [
            'tab' => 'Effects',
            'title' => 'Profile effects',
            'description' => 'An animation that plays over the profile card.',
            'create' => 'Add effect',
            'edit' => 'Edit effect',
            'image_help' => 'An animated APNG/GIF/WebP the size of a profile card.',
        ],
        'nick_style' => [
            'tab' => 'Name styles',
            'title' => 'Name styles',
            'description' => 'How a display name looks: gradient, glow, animation, font.',
            'create' => 'Add style',
            'edit' => 'Edit style',
        ],
    ],
    'empty' => 'Nothing here yet',
    'empty_hint' => 'Players pick items in the profile editor: free ones are worn right away, paid ones are bought from the balance. Add your own item or install a pack from a repository or an archive.',
    'empty_packs' => 'Install a pack',
    'empty_hint_nick' => 'Add the first nickname style.',
    'unpaid' => [
        'title' => 'Paid items can\'t be bought',
        'text' => 'Items are bought from the balance, and there is no way to top it up yet: no payment method is connected.',
        'action' => 'Connect payments',
    ],
    'hub' => [
        'title' => 'Cosmetics',
    ],
    'buttons' => [
        'add' => 'Add',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'toggle' => 'Enable / disable',
    ],
    'confirms' => [
        'delete' => 'Delete it? Users who equipped it will lose it.',
    ],
    'stats' => [
        'total' => 'Total',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'sales' => 'Sales',
        'revenue' => 'Revenue',
    ],
    'status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'no_file' => 'File not uploaded',
    ],
    'price' => [
        'free' => 'Free',
    ],
    'fields' => [
        'name' => [
            'label' => 'Name',
            'placeholder' => 'For example, Gold frame',
        ],
        'image' => [
            'label' => 'Image',
            'help' => 'A transparent-centre PNG that decorates the edge of the avatar.',
        ],
        'preview' => [
            'label' => 'Preview',
            'hint' => 'How the name looks on the dark and the light site theme. Blue stands for a role colour: it stays when the style sets no colour of its own.',
        ],
        'slug' => [
            'label' => 'Code',
            'help' => 'Filled in from the name on its own. Latin letters, digits and dashes; on the site it becomes the class .nick-style--code.',
        ],
        'css' => [
            'label' => 'Own CSS',
            'help' => 'For those who know CSS. Either plain declarations (color: …; text-shadow: …) or rules with “&” for the name itself: & { … }, &::before { … }, @keyframes, @media. Anything else is dropped. The user’s name colour is currentColor; change the fill with -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Font',
            'inherit' => 'Site default',
        ],
        'sort' => [
            'label' => 'Order',
            'help' => 'Lower numbers come first in the list.',
        ],
        'price' => [
            'label' => 'Price',
            'help' => '0 = free for everyone. Otherwise it is bought with balance or granted by an admin.',
        ],
        'owners' => [
            'label' => 'Owners',
        ],
        'revenue' => [
            'label' => 'Revenue',
        ],
        'active' => [
            'label' => 'Active',
            'help' => 'Inactive items stay in the catalogue but cannot be equipped.',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'look' => [
            'label' => 'Look',
            'color' => 'One colour',
            'gradient' => 'Gradient',
            'animation' => 'Animation',
            'custom' => 'Own CSS',
        ],
        'solid_color' => [
            'label' => 'Name colour',
        ],
        'grad_from' => [
            'label' => 'Start colour',
        ],
        'grad_to' => [
            'label' => 'End colour',
        ],
        'grad_dir' => [
            'label' => 'Direction',
            'right' => '→ Right',
            'down' => '↓ Down',
            'diagonal' => '↘ Diagonal',
        ],
        'anim' => [
            'label' => 'Which animation',
            'shimmer' => 'Shimmer',
            'pulse' => 'Glow',
            'rainbow' => 'Rainbow',
        ],
        'anim_color' => [
            'label' => 'Main colour',
        ],
        'anim_color2' => [
            'label' => 'Highlight colour',
        ],
        'more' => [
            'hint' => 'Own CSS, code and order in the list',
        ],
        'created_at' => [
            'label' => 'Created',
        ],
    ],
    'grant' => [
        'user' => 'Player',
        'grant' => [
            'title' => 'Grant to a player',
            'description' => 'The player can wear “:name” without buying it.',
            'submit' => 'Grant',
        ],
        'revoke' => [
            'title' => 'Take from a player',
            'description' => 'The player loses “:name”; a paid item they were wearing is taken off.',
            'submit' => 'Take',
        ],
        'no_user' => 'Pick a player.',
        'granted' => 'Granted: :name.',
        'revoked' => 'Item taken back.',
        'not_owned' => 'The player does not own this item.',
    ],
    'missing' => [
        'text' => 'No file for :count of these, so players see nothing. Download the files on the Packs tab.',
        'action' => 'Open Packs',
    ],
    'ai' => [
        'title' => 'Generate with AI',
        'hint' => 'Describe a style and Flute AI suggests variants',
        'prompt' => 'Style you want',
        'placeholder' => 'For example: neon violet with a shimmer',
        'colors' => 'Colors (optional)',
        'add_color' => 'Color',
        'remove_color' => 'Remove color',
        'generate' => 'Generate',
        'again' => 'More variants',
        'refine' => 'Refine',
        'refine_placeholder' => 'For example: make it brighter',
        'busy' => 'Flute AI is working on variants…',
        'pick' => 'Pick a variant to fill the fields below, then set the price and the rest as usual.',
        'picked' => 'Variant copied into the form. Review the CSS and save.',
        'halo' => 'An outline was added so the name reads on both themes.',
        'prompt_required' => 'Describe the style you want.',
        'failed' => 'Could not generate right now. Try again in a moment.',
        'nothing_safe' => 'No variant passed the safety and readability checks. Try again or reword the request.',
    ],
    'messages' => [
        'nothing_selected' => 'Nothing selected',
        'created' => 'Added.',
        'updated' => 'Saved.',
        'deleted' => 'Deleted.',
        'not_found' => 'Not found.',
        'name_required' => 'A name is required.',
        'image_required' => 'An image is required.',
        'image_invalid' => 'Upload an image or paste a link to it.',
        'slug_invalid' => 'Latin letters, digits and dashes only.',
        'slug_taken' => 'This code is already used.',
        'css_too_long' => 'The CSS is too long.',
        'css_empty' => 'Nothing is left of the CSS after checking. Review selectors and properties.',
        'look_not_built' => 'The style was not built. Pick the look again or reload the page.',
        'font_invalid' => 'Unknown font.',
    ],
];
