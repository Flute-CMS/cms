<?php

return [
    'title' => 'Reports & requests',
    'description' => 'Everything waiting for a moderator: reports, requests, applications and content on review',
    'columns' => [
        'item' => 'Item',
        'author' => 'From',
        'state' => 'State',
        'age' => 'When',
        'claim' => 'Worked by',
    ],
    'claim' => [
        'free' => 'Unclaimed',
        'taken' => 'In work',
        'mine' => 'Mine',
    ],
    'urgent' => 'Urgent',
    'empty' => [
        'items' => 'Nothing here, all caught up.',
        'no_sources_title' => 'No queues yet',
        'no_sources_text' => 'This list fills up once you install a module with reports, requests or applications.',
        'no_sources_action' => 'Open the catalogue',
        'no_access_title' => 'No access to any queue',
        'no_access_text' => 'Your role holds no permission for any queue. Ask the project owner to grant one.',
        'foreign_title' => 'No access to this queue',
        'foreign_text' => 'Your role holds no permission for it. Your own queues are still open to you.',
        'foreign_back' => 'Back to my queues',
    ],
    'done' => 'Done',
    'gone' => 'This item is already handled or is not available to you.',
    'bulk_done' => 'Processed: :done. Skipped: :skipped.',
    'none_selected' => 'Select at least one item.',
];
