<?php

return [
    'title' => 'Navegación',
    'description' => 'Esta página muestra todos los elementos de navegación creados en Flute',
    'reorder_hint' => 'Arrastra los elementos por el asa para reordenarlos, o suelta uno sobre otro para anidarlo (hasta tres niveles). También puedes usar las flechas arriba/abajo. Los cambios se guardan automáticamente.',
    'preview' => [
        'title' => 'Vista previa de la barra de navegación',
    ],
    'table' => [
        'title' => 'Título',
        'actions' => 'Acciones',
    ],
    'buttons' => [
        'create' => 'Crear elemento',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
        'move_up' => 'Mover arriba',
        'move_down' => 'Mover abajo',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Elemento padre',
            'help' => 'Anida este elemento bajo otro. Déjalo vacío para un elemento de nivel superior.',
            'none' => 'Sin padre (nivel superior)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Crear elemento de navegación',
            'edit_title' => 'Editar elemento de navegación',
            'fields' => [
                'title' => [
                    'label' => 'Título',
                    'placeholder' => 'Introduce el título del elemento',
                    'help' => 'Título del elemento de navegación',
                ],
                'description' => [
                    'label' => 'Descripción',
                    'placeholder' => 'Introduce la descripción del elemento (opcional)',
                    'help' => 'Descripción opcional del elemento de navegación',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Introduce la URL (p. ej., /home)',
                    'help' => 'Dirección del enlace. Déjala vacía si el elemento tiene hijos.',
                ],
                'new_tab' => [
                    'label' => 'Abrir en una pestaña nueva',
                    'help' => 'Solo funciona si se establece una URL',
                ],
                'icon' => [
                    'label' => 'Icono',
                    'placeholder' => 'Introduce el icono (p. ej., sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Visibilidad',
                    'help' => 'Quién puede ver este elemento de navegación',
                    'options' => [
                        'all' => 'Todos',
                        'guests' => 'Solo invitados',
                        'logged_in' => 'Solo usuarios registrados',
                    ],
                ],
                'visibility' => [
                    'label' => 'Tipo de visualización',
                    'help' => 'Dónde se mostrará este elemento',
                    'options' => [
                        'all' => 'Todos',
                        'desktop' => 'Solo escritorio',
                        'mobile' => 'Solo móvil',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Roles',
                'help' => 'Qué roles pueden ver este elemento. Si no seleccionas ninguno, será visible para todos los usuarios',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => '¿Seguro que quieres eliminar este elemento de navegación?',
    ],
    'messages' => [
        'url_invalid' => 'Un enlace empieza por /, # o https://',
        'invalid_sort_data' => 'Datos de ordenación no válidos.',
        'item_created' => 'Elemento de navegación creado.',
        'item_updated' => 'Elemento de navegación actualizado.',
        'item_deleted' => 'Elemento de navegación eliminado.',
        'item_not_found' => 'Elemento de navegación no encontrado.',
        'item_has_children' => 'No se puede eliminar un elemento con elementos hijos.',
        'reordered' => 'Orden de navegación actualizado.',
        'parent_locked' => 'Este elemento está dentro de un elemento de menú de un rol superior. Solo alguien de ese rango puede sacarlo.',
        'delete_locked' => 'Guardado. Se conservaron los elementos de un rol superior: :items. Solo alguien de ese rango puede eliminarlos.',
        'too_deep' => 'No guardado. «:item» contiene elementos de un rol superior y, en esta posición, superarían los :levels niveles de profundidad. Coloca «:item» más arriba.',
    ],
    'empty' => [
        'title' => 'No hay elementos de navegación',
        'sub' => 'Crea elementos para construir la navegación del sitio',
    ],
];
