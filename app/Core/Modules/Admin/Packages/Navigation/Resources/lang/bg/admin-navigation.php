<?php

return [
    'title' => 'Navigation',
    'description' => 'This page lists all navigation items created in Flute',
    'reorder_hint' => 'Плъзнете елементите за дръжката, за да ги пренаредите, или пуснете един върху друг, за да го вложите (до три нива). Можете да използвате и стрелките нагоре/надолу. Промените се запазват автоматично.',
    'preview' => [
        'title' => 'Преглед на навигационната лента',
    ],
    'table' => [
        'title' => 'Title',
        'actions' => 'Actions',
    ],
    'buttons' => [
        'create' => 'Create Item',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'move_up' => 'Преместване нагоре',
        'move_down' => 'Преместване надолу',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Родителски елемент',
            'help' => 'Вложете този елемент под друг. Оставете празно за елемент от най-горно ниво.',
            'none' => 'Без родител (най-горно ниво)',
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
        'url_invalid' => 'Връзката започва с /, # или https://',
        'invalid_sort_data' => 'Invalid sort data.',
        'item_created' => 'Navigation item created successfully.',
        'item_updated' => 'Navigation item updated successfully.',
        'item_deleted' => 'Navigation item deleted successfully.',
        'item_not_found' => 'Navigation item not found.',
        'item_has_children' => 'Елемент с поделементи не може да бъде изтрит.',
        'reordered' => 'Редът на навигацията е обновен.',
        'parent_locked' => 'Този елемент е в меню на по-висока роля. Само потребител с тази роля може да го премести навън.',
        'delete_locked' => 'Запазено. Елементите за по-висока роля бяха запазени: :items. Само потребител с тази роля може да ги изтрие.',
        'too_deep' => 'Не е запазено. «:item» съдържа елементи за по-висока роля и на това място те ще бъдат на повече от :levels нива. Преместете «:item» по-нагоре.',
    ],
    'empty' => [
        'title' => 'Няма навигационни елементи',
        'sub' => 'Създайте елементи, за да изградите навигацията на сайта',
    ],
];
