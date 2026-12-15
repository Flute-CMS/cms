<?php

return [
    'title' => [
        'list' => 'Marcos de avatar',
        'description' => 'Superposiciones decorativas que los usuarios pueden equipar alrededor de su avatar.',
        'create' => 'Añadir marco',
        'edit' => 'Editar marco',
    ],
    'kinds' => [
        'packs_tab' => 'Paquetes',
        'frame' => [
            'tab' => 'Marcos de avatar',
            'title' => 'Marcos de avatar',
            'description' => 'Superposiciones decorativas que los usuarios pueden equipar alrededor de su avatar.',
            'create' => 'Añadir marco',
            'edit' => 'Editar marco',
            'image_help' => 'Un PNG con centro transparente que decora el borde del avatar.',
        ],
        'profile_frame' => [
            'tab' => 'Marcos de perfil',
            'title' => 'Marcos de perfil',
            'description' => 'Decoración alrededor de toda la tarjeta de perfil; sobresale de los bordes de la tarjeta.',
            'create' => 'Añadir marco de perfil',
            'edit' => 'Editar marco de perfil',
            'image_help' => 'Un PNG/WebP/SVG cuadrado con centro transparente, dividido en 3×3: las esquinas nunca se escalan y los centros de los bordes se repiten, así que se adapta a una tarjeta de cualquier altura. Mantén el arte en el tercio exterior de cada lado.',
        ],
        'effect' => [
            'tab' => 'Efectos',
            'title' => 'Efectos de perfil',
            'description' => 'Una animación que se reproduce sobre la tarjeta de perfil.',
            'create' => 'Añadir efecto',
            'edit' => 'Editar efecto',
            'image_help' => 'Un APNG/GIF/WebP animado del tamaño de una tarjeta de perfil.',
        ],
        'nick_style' => [
            'tab' => 'Estilos de nombre',
            'title' => 'Estilos de nombre',
            'description' => 'Cómo se ve un nombre visible: degradado, resplandor, animación, fuente.',
            'create' => 'Añadir estilo',
            'edit' => 'Editar estilo',
        ],
    ],
    'empty' => 'Aún no hay nada aquí.',
    'empty_hint' => 'Añade tu propio artículo o instala un paquete listo para usar.',
    'empty_packs' => 'Instalar un paquete',
    'empty_hint_nick' => 'Añade el primer estilo de apodo.',
    'unpaid' => [
        'title' => 'Los artículos de pago no se pueden comprar',
        'text' => 'Los artículos se compran con el saldo, y aún no hay forma de recargarlo: no hay ningún método de pago conectado.',
        'action' => 'Conectar pagos',
    ],
    'hub' => [
        'title' => 'Cosméticos',
    ],
    'buttons' => [
        'add' => 'Añadir',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
        'toggle' => 'Activar / desactivar',
    ],
    'confirms' => [
        'delete' => '¿Eliminarlo? Los usuarios que lo equiparon lo perderán.',
    ],
    'stats' => [
        'total' => 'Total',
        'active' => 'Activos',
        'inactive' => 'Inactivos',
        'sales' => 'Ventas',
        'revenue' => 'Ingresos',
    ],
    'status' => [
        'active' => 'Activo',
        'inactive' => 'Inactivo',
        'no_file' => 'Archivo no subido',
    ],
    'price' => [
        'free' => 'Gratis',
    ],
    'fields' => [
        'name' => [
            'label' => 'Nombre',
            'placeholder' => 'Por ejemplo, marco dorado',
        ],
        'image' => [
            'label' => 'Imagen',
            'help' => 'Un PNG con centro transparente que decora el borde del avatar.',
        ],
        'preview' => [
            'label' => 'Vista previa',
            'hint' => 'Cómo se ve el nombre en el tema oscuro y el claro del sitio. El azul representa el color de un rol: se mantiene cuando el estilo no define un color propio.',
        ],
        'slug' => [
            'label' => 'Código',
            'help' => 'Se rellena a partir del nombre automáticamente. Letras latinas, dígitos y guiones; en el sitio se convierte en la clase .nick-style--code.',
        ],
        'css' => [
            'label' => 'CSS propio',
            'help' => 'Para quienes saben CSS. Ya sean declaraciones simples (color: …; text-shadow: …) o reglas con «&» para el propio nombre: & { … }, &::before { … }, @keyframes, @media. Todo lo demás se descarta. El color del nombre del usuario es currentColor; cambia el relleno con -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Fuente',
            'inherit' => 'Predeterminada del sitio',
        ],
        'sort' => [
            'label' => 'Orden',
            'help' => 'Los números más bajos aparecen primero en la lista.',
        ],
        'price' => [
            'label' => 'Precio',
            'help' => '0 = gratis para todos. De lo contrario, se compra con saldo o lo concede un administrador.',
        ],
        'owners' => [
            'label' => 'Propietarios',
        ],
        'revenue' => [
            'label' => 'Ingresos',
        ],
        'active' => [
            'label' => 'Activo',
            'help' => 'Los artículos inactivos permanecen en el catálogo pero no se pueden equipar.',
        ],
        'status' => [
            'label' => 'Estado',
        ],
        'look' => [
            'label' => 'Aspecto',
            'color' => 'Un color',
            'gradient' => 'Degradado',
            'animation' => 'Animación',
            'custom' => 'CSS propio',
        ],
        'solid_color' => [
            'label' => 'Color del nombre',
        ],
        'grad_from' => [
            'label' => 'Color inicial',
        ],
        'grad_to' => [
            'label' => 'Color final',
        ],
        'grad_dir' => [
            'label' => 'Dirección',
            'right' => '→ Derecha',
            'down' => '↓ Abajo',
            'diagonal' => '↘ Diagonal',
        ],
        'anim' => [
            'label' => 'Qué animación',
            'shimmer' => 'Brilo',
            'pulse' => 'Resplandor',
            'rainbow' => 'Arcoíris',
        ],
        'anim_color' => [
            'label' => 'Color principal',
        ],
        'anim_color2' => [
            'label' => 'Color de resaltado',
        ],
        'more' => [
            'hint' => 'CSS propio, código y orden en la lista',
        ],
        'created_at' => [
            'label' => 'Creado',
        ],
    ],
    'grant' => [
        'user' => 'Jugador',
        'grant' => [
            'title' => 'Conceder a un jugador',
            'description' => 'El jugador puede llevar «:name» sin comprarlo.',
            'submit' => 'Conceder',
        ],
        'revoke' => [
            'title' => 'Quitar a un jugador',
            'description' => 'El jugador pierde «:name»; si llevaba puesto un artículo de pago, se le retira.',
            'submit' => 'Quitar',
        ],
        'no_user' => 'Elige un jugador.',
        'granted' => 'Concedido: :name.',
        'revoked' => 'Artículo retirado.',
        'not_owned' => 'El jugador no posee este artículo.',
    ],
    'missing' => [
        'text' => 'No hay archivo para :count de estos, así que los jugadores no ven nada. Descarga los archivos en la pestaña Packs.',
        'action' => 'Abrir Packs',
    ],
    'ai' => [
        'title' => 'Generar con IA',
        'hint' => 'Describe un estilo y Flute AI sugiere variantes',
        'prompt' => 'Estilo que quieres',
        'placeholder' => 'Por ejemplo: violeta neón con un brillo',
        'colors' => 'Colores (opcional)',
        'add_color' => 'Color',
        'remove_color' => 'Quitar color',
        'generate' => 'Generar',
        'again' => 'Más variantes',
        'refine' => 'Refinar',
        'refine_placeholder' => 'Por ejemplo: hazlo más brillante',
        'busy' => 'Flute AI está trabajando en las variantes…',
        'pick' => 'Elige una variante para rellenar los campos de abajo y luego define el precio y el resto como de costumbre.',
        'picked' => 'Variante copiada al formulario. Revisa el CSS y guarda.',
        'halo' => 'Se añadió un contorno para que el nombre se lea en ambos temas.',
        'prompt_required' => 'Describe el estilo que quieres.',
        'failed' => 'No se pudo generar ahora mismo. Inténtalo de nuevo en un momento.',
        'nothing_safe' => 'Ninguna variante superó las comprobaciones de seguridad y legibilidad. Inténtalo de nuevo o reformula la solicitud.',
    ],
    'messages' => [
        'nothing_selected' => 'Nada seleccionado',
        'created' => 'Añadido.',
        'updated' => 'Guardado.',
        'deleted' => 'Eliminado.',
        'not_found' => 'No encontrado.',
        'name_required' => 'Se requiere un nombre.',
        'image_required' => 'Se requiere una imagen.',
        'image_invalid' => 'Sube una imagen o pega un enlace a ella.',
        'slug_invalid' => 'Solo letras latinas, dígitos y guiones.',
        'slug_taken' => 'Este código ya está en uso.',
        'css_too_long' => 'El CSS es demasiado largo.',
        'css_empty' => 'No queda nada del CSS tras la comprobación. Revisa los selectores y las propiedades.',
        'look_not_built' => 'El estilo no se generó. Elige de nuevo el aspecto o recarga la página.',
        'font_invalid' => 'Fuente desconocida.',
    ],
];
