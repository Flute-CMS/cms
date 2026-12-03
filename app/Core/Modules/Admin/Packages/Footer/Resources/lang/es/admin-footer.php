<?php

return [
    'title' => 'Pie de página',
    'description' => 'Gestiona los elementos del pie de página y los enlaces sociales',
    'tabs' => [
        'main_elements' => 'Elementos principales',
        'social' => 'Redes sociales',
    ],
    'table' => [
        'title' => 'Título',
        'icon' => 'Icono',
        'url' => 'URL',
        'actions' => 'Acciones',
    ],
    'sections' => [
        'main_links' => [
            'title' => 'Enlaces principales',
            'description' => 'Esta página muestra todos los elementos del pie de página creados en Flute',
        ],
        'social_links' => [
            'title' => 'Enlaces sociales del pie de página',
            'description' => 'Esta página muestra todas las redes sociales que aparecen en el pie de página del sitio',
        ],
    ],
    'buttons' => [
        'create' => 'Crear',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => 'Crear elemento del pie de página',
            'edit_title' => 'Editar elemento del pie de página',
            'fields' => [
                'title' => [
                    'label' => 'Título',
                    'placeholder' => 'Introduce el título del elemento',
                    'help' => 'Título del elemento del pie de página',
                ],
                'icon' => [
                    'label' => 'Icono',
                    'placeholder' => 'Introduce el icono (p. ej., sl.linear.home)',
                    'help' => 'Identificador del icono (opcional)',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Introduce la URL (p. ej., /contact)',
                    'help' => 'Dirección del enlace. Déjala vacía si el elemento tiene hijos.',
                ],
                'new_tab' => [
                    'label' => 'Abrir en una pestaña nueva',
                    'help' => 'Solo funciona si se establece una URL',
                ],
            ],
        ],
        'social' => [
            'create_title' => 'Crear red social',
            'edit_title' => 'Editar red social',
            'fields' => [
                'name' => [
                    'label' => 'Nombre',
                    'placeholder' => 'Introduce el nombre de la red social',
                    'help' => 'Nombre de la red social (p. ej., Discord)',
                ],
                'icon' => [
                    'label' => 'Icono',
                    'placeholder' => 'Introduce el icono (p. ej., si.brands.discord)',
                    'help' => 'Identificador del icono, p. ej. "si.brands.discord"',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Introduce la URL (p. ej., https://discord.gg/yourpage)',
                    'help' => 'Enlace a la página de tu red social',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => '¿Seguro que quieres eliminar este elemento del pie de página?',
        'delete_social' => '¿Seguro que quieres eliminar esta red social?',
    ],
    'messages' => [
        'url_invalid' => 'Un enlace empieza por /, # o https://',
        'url_required' => 'El enlace es obligatorio',
        'invalid_sort_data' => 'Datos de ordenación no válidos.',
        'item_created' => 'Elemento del pie de página creado.',
        'item_updated' => 'Elemento del pie de página actualizado.',
        'item_deleted' => 'Elemento del pie de página eliminado.',
        'item_not_found' => 'No se encontró el elemento del pie de página.',
        'social_created' => 'Red social creada.',
        'social_updated' => 'Red social actualizada.',
        'social_deleted' => 'Red social eliminada.',
        'social_not_found' => 'No se encontró la red social.',
        'item_has_children' => 'No se puede eliminar el elemento del pie de página porque tiene elementos hijos.',
    ],
    'empty' => [
        'title' => 'No hay elementos en el pie de página',
        'sub' => 'Crea elementos para mostrarlos en el pie de página del sitio',
        'socials' => [
            'title' => 'No hay enlaces sociales',
            'sub' => 'Añade enlaces a tus redes sociales',
        ],
    ],
    'position' => 'Orden',
    'nothing_selected' => 'No hay nada seleccionado.',
    'items_tab' => 'Elementos principales',
    'socials_tab' => 'Redes sociales',
    'add_item' => 'Añadir elemento',
    'add_social' => 'Añadir red social',
    'reorder_note_title' => 'Arrastra para reordenar',
    'reorder_note_text' => 'Arrastra los elementos por el asa para cambiar su orden, o suelta uno sobre otro para anidarlo (hasta dos niveles). Los cambios se guardan automáticamente.',
    'tree_empty' => 'Aún no hay elementos en el pie de página. Usa "Añadir elemento" para crear uno.',
    'preview' => [
        'title' => 'Vista previa del pie de página',
    ],
];
