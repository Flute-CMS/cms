<?php

return [
    'buttons' => [
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ],
    'messages' => [
        'nothing_selected' => 'Nada seleccionado',
    ],
    'oauth' => [
        'title' => [
            'list' => 'Aplicaciones OAuth',
            'description' => 'Otros sitios y apps donde los jugadores pueden iniciar sesión con su cuenta de este sitio.',
            'create' => 'Registrar aplicación',
            'edit' => 'Editar aplicación',
        ],
        'empty' => 'Aún no hay aplicaciones OAuth',
        'empty_hint' => 'Registra una app para que otro sitio o bot permita a tus jugadores iniciar sesión con su cuenta aquí.',
        'buttons' => [
            'add' => 'Registrar aplicación',
            'regenerate' => 'Reemplazar secreto',
        ],
        'confirms' => [
            'regenerate' => '¿Reemplazar el secreto de esta aplicación? El anterior deja de funcionar de inmediato.',
            'delete' => '¿Eliminar esta aplicación? Los jugadores ya no podrán iniciar sesión a través de ella.',
        ],
        'reveal' => [
            'title' => 'Copia el secreto de la app ahora',
            'text' => 'El secreto de ":name" (ID :client_id) se muestra solo una vez. Si lo pierdes, solo podrás emitir uno nuevo.',
        ],
        'stats' => [
            'total' => 'Aplicaciones',
            'confidential' => 'Apps de servidor',
            'public' => 'Apps de navegador y móviles',
        ],
        'type' => [
            'confidential' => 'App de servidor',
            'public' => 'App de navegador o móvil',
        ],
        'grants' => [
            'authorization_code' => 'Iniciar sesión de jugadores',
            'refresh_token' => 'Mantener la sesión iniciada',
            'client_credentials' => 'Funcionar por sí sola, sin un jugador',
        ],
        'scopes' => [
            'openid' => 'Saber quién inició sesión',
            'profile' => 'Ver el nombre y el avatar',
            'email' => 'Ver la dirección de correo electrónico',
        ],
        'fields' => [
            'name' => [
                'label' => 'Nombre de la aplicación',
                'placeholder' => 'Sitio del clan',
                'help' => 'Los jugadores ven este nombre cuando la app les pide iniciar sesión.',
            ],
            'client_id' => [
                'label' => 'ID de la aplicación',
            ],
            'type' => [
                'label' => 'Tipo',
            ],
            'scopes' => [
                'label' => 'A qué puede acceder la app',
                'help' => 'El jugador ve esta lista y la acepta al iniciar sesión.',
            ],
            'grants' => [
                'label' => 'Qué puede hacer la app con el inicio de sesión',
                'help' => 'Cámbialo solo si el desarrollador de la app lo solicita. Funcionar sin un jugador es solo para apps de servidor.',
            ],
            'redirect_uris' => [
                'label' => 'Direcciones de retorno',
                'help' => 'Dónde llega el jugador tras iniciar sesión. El desarrollador de la app te las proporciona. Escribe una dirección y pulsa Enter; se rechaza el inicio de sesión a cualquier otra dirección.',
            ],
            'confidential' => [
                'label' => 'Tipo de aplicación',
                'server' => 'Sitio o bot en un servidor',
                'public' => 'App de navegador o móvil',
                'help' => 'Un sitio o bot en un servidor recibe una contraseña secreta, que se muestra una sola vez tras guardar. Una app de navegador o móvil no puede guardar un secreto, así que no recibe ninguno.',
            ],
            'created_at' => [
                'label' => 'Creada',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Añade al menos una dirección de retorno que empiece por https://.',
            'created' => 'Aplicación registrada. Copia el secreto ahora, solo se muestra una vez.',
            'created_public' => 'Aplicación registrada.',
            'updated' => 'Aplicación actualizada.',
            'deleted' => 'Aplicación eliminada.',
            'not_found' => 'Aplicación no encontrada.',
            'secret_rotated' => 'Secreto reemplazado. Cópialo ahora, solo se muestra una vez.',
            'public_no_secret' => 'Las apps de navegador y móviles no tienen secreto que reemplazar.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'El sitio avisa a otro servicio cuando ocurre algo aquí (un pago, un nuevo jugador) para que pueda reaccionar: publicar en Discord, entregar una recompensa.',
            'create' => 'Añadir webhook',
            'edit' => 'Editar webhook',
        ],
        'empty' => 'Aún no hay webhooks',
        'empty_hint' => 'Añade una dirección y elige qué eventos notificarle.',
        'buttons' => [
            'add' => 'Añadir webhook',
            'test' => 'Enviar una prueba',
            'pause' => 'Pausar',
            'resume' => 'Reanudar',
            'rotate' => 'Reemplazar clave de firma',
        ],
        'alerts' => [
            'stopped' => 'Un webhook se detuvo tras varios fallos',
            'stopped_text' => 'La dirección falló :count veces seguidas, así que el sitio dejó de enviarle datos. Revisa la dirección y reanuda el webhook.',
            'queue_off' => 'Los webhooks no se están enviando',
            'queue_off_text' => 'La cola de tareas no está en ejecución, así que los eventos se están acumulando. Revisa el programador en el diagnóstico.',
            'queue_check' => 'Abrir programador',
        ],
        'confirms' => [
            'delete' => '¿Eliminar este webhook? Dejará de recibir eventos de inmediato.',
            'rotate' => '¿Reemplazar la clave de firma? La anterior deja de funcionar de inmediato, así que actualiza tu servicio.',
        ],
        'reveal' => [
            'title' => 'Copia la clave de firma ahora',
            'text' => 'La clave de :url se muestra solo una vez. Tu servicio la usa para comprobar que una petición provino de este sitio.',
        ],
        'stats' => [
            'total' => 'Direcciones',
            'active' => 'Activo',
            'paused' => 'En pausa',
        ],
        'status' => [
            'active' => 'Activo',
            'paused' => 'En pausa',
            'failing' => 'Con fallos',
            'failing_hint' => 'Entregas fallidas seguidas: :count. Una entrega con éxito reinicia el contador.',
        ],
        'groups' => [
            'everything' => 'Feed completo',
            'players' => 'Jugadores',
            'payments' => 'Pagos y compras',
            'moderation' => 'Moderación y comentarios',
        ],
        'failures_count' => ':count fallo|:count fallos',
        'http' => [
            'no_response' => 'sin respuesta',
            '2xx' => 'aceptada',
            '3xx' => 'redirección, los webhooks no la siguen',
            '4xx' => 'la dirección rechazó la petición',
            '5xx' => 'error en el lado receptor',
            401 => 'se requiere autorización',
            403 => 'acceso denegado',
            404 => 'dirección no encontrada, revisa la URL',
            405 => 'la dirección rechaza estas peticiones, revisa la URL',
            410 => 'dirección eliminada',
            413 => 'mensaje demasiado grande',
            429 => 'demasiadas peticiones',
        ],
        'http_short' => [
            'ok' => 'Aceptada',
            'redirect' => 'Redirección',
            'rejected' => 'Rechazada',
            'server_error' => 'Error del servidor',
            'no_response' => 'Sin respuesta',
        ],
        'events' => [
            'all' => 'Todos los eventos, incluidos los futuros',
            'webhook_test' => 'Prueba de webhook',
            'user_registered' => 'Se registró un nuevo jugador',
            'user_updated' => 'Un jugador cambió su perfil',
            'payment_completed' => 'Se completó un pago',
            'payment_refunded' => 'Se reembolsó un pago, total o parcialmente',
            'payment_dispute_opened' => 'El pagador impugnó un pago ante su banco',
            'payment_dispute_resolved' => 'Se resolvió una disputa de pago',
            'moderation_item_arrived' => 'Llegó un nuevo registro a una cola de moderación',
            'comment_published' => 'Un comentario se hizo visible para todos',
            'player_linked' => 'Se vinculó una cuenta de juego a una cuenta del sitio',
            'player_unlinked' => 'Se desvinculó una cuenta de juego de una cuenta del sitio',
            'purchase_completed' => 'Se compró algo con el saldo del sitio',
            'purchase_refunded' => 'Se devolvió el dinero de una compra con saldo',
        ],
        'formats' => [
            'json' => 'Mi propio servicio',
            'discord' => 'Canal de Discord',
        ],
        'fields' => [
            'url' => [
                'label' => 'Dirección',
                'help_json' => 'Una dirección https:// de tu servicio. El sitio envía allí los detalles del evento como JSON. Al guardar recibirás una clave secreta una sola vez: tu servicio la usa para comprobar que un mensaje proviene realmente de este sitio.',
                'help_json_edit' => 'Los eventos llegan aquí como JSON. La clave de firma se mostró al crear el webhook; emite una nueva desde el menú de la fila con «Reemplazar clave de firma».',
                'help_discord' => 'Cópiala en Discord: ajustes del canal → Integraciones → Webhooks. El sitio publicará un mensaje listo en ese canal.',
            ],
            'format' => [
                'label' => 'Dónde notificar',
            ],
            'events' => [
                'label' => 'Eventos',
                'help' => 'Qué notificar a esta dirección.',
            ],
            'active' => [
                'label' => 'Activo',
                'help' => 'Desactívalo para dejar de notificar un tiempo sin eliminar el webhook.',
            ],
            'state' => [
                'label' => 'Estado',
            ],
            'failures' => [
                'label' => 'Fallos',
            ],
            'last_status' => [
                'label' => 'Último estado',
            ],
            'created_at' => [
                'label' => 'Creado',
            ],
        ],
        'messages' => [
            'url_private' => 'La dirección debe ser accesible desde internet. Las direcciones locales o inexistentes no funcionarán.',
            'url_https' => 'Introduce una dirección completa que empiece por https://',
            'discord_url' => 'Una dirección de webhook de Discord tiene el formato https://discord.com/api/webhooks/… Cópiala desde los ajustes del canal: Integraciones → Webhooks.',
            'created_unsigned' => 'Webhook añadido.',
            'events_required' => 'Selecciona al menos un evento.',
            'created' => 'Webhook añadido. Copia ahora la clave secreta, solo se muestra una vez.',
            'updated' => 'Webhook actualizado.',
            'secret_rotated' => 'Clave de firma reemplazada. Cópiala ahora, se muestra solo una vez.',
            'deleted' => 'Webhook eliminado.',
            'not_found' => 'Webhook no encontrado.',
            'resumed' => 'Webhook reanudado.',
            'paused' => 'Webhook pausado.',
            'test_ok' => 'El evento de prueba llegó, la dirección respondió :status.',
            'test_failed' => 'El evento de prueba no llegó: :reason',
        ],
    ],
];
