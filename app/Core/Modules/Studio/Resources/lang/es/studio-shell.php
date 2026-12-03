<?php

return [
    'regions' => [
        'start' => 'Inicio',
        'center' => 'Centro',
        'end' => 'Fin',
        'controls' => 'Controles',
    ],
    'fields' => [
        'holder' => 'Nombre después de ©',
        'region' => 'Posición',
        'show' => 'Mostrar',
        'slot' => 'Widgets',
        'placement' => 'Abre',
    ],
    'about' => [
        'menu' => 'Los elementos del menú se configuran en el panel de administración. Aquí solo puedes mover el menú.',
        'links' => 'Las columnas y los enlaces del pie de página se configuran en el panel de administración.',
        'socials' => 'La lista de enlaces sociales se configura en el panel de administración.',
        'copyright' => 'El año se actualiza solo. Los enlaces legales y el texto bajo la línea se configuran en el panel de administración.',
        'edit_menu' => 'Editar menú',
        'edit_links' => 'Editar enlaces',
        'edit_socials' => 'Editar enlaces sociales',
        'edit_footer' => 'Editar textos del pie de página',
        'widgets' => 'Los módulos colocan aquí sus iconos de cabecera. Puedes mover este espacio, y cada icono se configura en su propio módulo.',
        'widgets_none' => 'Ningún módulo coloca nada aquí todavía.',
        'widgets_more' => 'Sin nombre: :count más',
        'search' => 'Buscar en el sitio',
        'widgets_others' => ':count más sin nombre',
        'widgets_go' => 'Al eliminar este bloque también se quitan de la cabecera: :names.',
        'widgets_gone' => 'Bloque eliminado. Junto con él se quitaron de la cabecera: :names.',
        'edit_widget' => 'Configurar: :name',
    ],
    'placements' => [
        'bottom-start' => 'Abajo, alineado a la izquierda',
        'bottom-end' => 'Abajo, alineado a la derecha',
        'top-start' => 'Arriba, alineado a la izquierda',
        'top-end' => 'Arriba, alineado a la derecha',
    ],
    'slots' => [
        'logo' => 'Junto al logo',
        'logo-bare' => 'Junto al logo (sin fondo)',
        'actions' => 'Lado derecho de la cabecera',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'Logo',
            'variants' => [
                'default' => 'Cabecera',
                'strip' => 'Cabecera estrecha',
                'sidebar' => 'Barra lateral',
                'footer' => 'Pie de página',
            ],
        ],
        'widgets' => [
            'label' => 'Widgets de módulos',
            'variants' => [
                'default' => 'Predeterminado',
            ],
        ],
        'nav-menu' => [
            'label' => 'Menú superior',
            'variants' => [
                'default' => 'Predeterminado',
            ],
        ],
        'sidebar-menu' => [
            'label' => 'Menú de la barra lateral',
            'variants' => [
                'default' => 'Predeterminado',
            ],
        ],
        'search' => [
            'label' => 'Búsqueda',
            'variants' => [
                'default' => 'Botón',
                'sidebar' => 'Barra lateral',
            ],
        ],
        'notifications' => [
            'label' => 'Notificaciones',
            'variants' => [
                'default' => 'Campana',
            ],
        ],
        'profile' => [
            'label' => 'Perfil e inicio de sesión',
            'variants' => [
                'default' => 'Predeterminado',
            ],
        ],
        'language' => [
            'label' => 'Idioma',
            'variants' => [
                'default' => 'Cabecera',
                'footer' => 'Pie de página',
            ],
        ],
        'theme' => [
            'label' => 'Tema',
            'variants' => [
                'default' => 'Menú',
                'segmented' => 'Botones',
            ],
        ],
        'socials' => [
            'label' => 'Redes sociales',
            'variants' => [
                'default' => 'Pie de página',
                'sidebar' => 'Barra lateral',
            ],
        ],
        'links' => [
            'label' => 'Enlaces del pie de página',
            'variants' => [
                'default' => 'Columnas',
            ],
        ],
        'copyright' => [
            'label' => 'Copyright',
            'variants' => [
                'default' => 'Línea',
            ],
        ],
        'crumbs' => [
            'label' => 'Migas de pan',
            'variants' => [
                'default' => 'Predeterminado',
            ],
        ],
        'balance' => [
            'label' => 'Saldo',
            'variants' => [
                'default' => 'Saldo',
                'guest' => 'Recarga de invitado',
            ],
        ],
    ],
];
