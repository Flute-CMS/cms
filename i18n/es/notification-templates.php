<?php

return [
    'vars' => [
        'account' => 'Cuenta',
        'name' => 'Nombre de usuario',
        'ip' => 'Dirección IP',
        'device' => 'Dispositivo / navegador',
        'time' => 'Fecha y hora',
        'amount' => 'Importe',
        'balance' => 'Saldo actual',
        'sender' => 'Remitente',
        'gateway' => 'Método de pago',
        'transaction_id' => 'ID de transacción',
        'item' => 'Rol o artículo',
        'date' => 'Fecha de caducidad',
        'url' => 'Enlace',
    ],
    'welcome' => [
        'label' => 'Bienvenido tras el registro',
        'title' => '¡Bienvenido, {name}!',
        'content' => 'Gracias por registrarte. ¡Te damos la bienvenida!',
    ],
    'new_device_login' => [
        'title' => 'Inicio de sesión desde un nuevo dispositivo',
        'content' => 'Se ha detectado un inicio de sesión desde un nuevo dispositivo: {device} (IP: {ip}) el {time}. Si no has sido tú, cambia tu contraseña de inmediato.',
    ],
    'password_changed' => [
        'title' => 'Contraseña cambiada',
        'content' => 'Tu contraseña se cambió el {time}. Si no has hecho este cambio, ponte en contacto con el soporte de inmediato.',
    ],
    'owner_recovered' => [
        'title' => 'Acceso del propietario recuperado',
        'content' => 'La contraseña de {account} se cambió mediante la comprobación de archivo en el servidor el {time} desde {ip}. Si no has sido tú, cambia la contraseña y revisa quién puede editar los archivos del sitio.',
    ],
    'payment_success' => [
        'title' => 'Pago completado',
        'content' => 'Tu pago de {amount} mediante {gateway} se ha procesado. Transacción: {transaction_id}.',
        'view_history' => 'Historial de pagos',
    ],
    'balance_topup' => [
        'title' => 'Saldo recargado',
        'content' => 'Tu saldo se ha recargado en {amount}. Saldo actual: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Reembolso de factura',
        'title' => 'Reembolso de la factura {transaction_id}',
        'content' => 'Se ha reembolsado el pago {transaction_id} ({amount}). Lo que abonó se ha descontado de tu saldo.',
    ],
    'purchases_unblocked' => [
        'title' => 'Las compras vuelven a estar disponibles',
        'content' => 'El pago reembolsado ya está liquidado, así que se ha levantado el bloqueo de compras.',
    ],
    'balance_transfer_received' => [
        'title' => 'Transferencia recibida',
        'content' => '{sender} te ha enviado {amount}.',
    ],
    'invoice_created' => [
        'title' => 'Factura creada',
        'content' => 'Se ha creado una factura de {amount} mediante {gateway}. Completa el pago para recargar tu saldo.',
        'pay_now' => 'Pagar ahora',
    ],
    'email_verified' => [
        'title' => 'Correo electrónico confirmado',
        'content' => 'Tu dirección de correo electrónico se ha verificado. Ya tienes disponibles todas las funciones.',
    ],
    'grant_expiring' => [
        'label' => 'Una compra está a punto de caducar',
        'title' => 'Caduca pronto: {item}',
        'content' => '«{item}» está activo hasta el {date}. Renuévalo para mantener el acceso.',
    ],
    'grant_expired' => [
        'label' => 'Una compra ha caducado',
        'title' => 'Caducado: {item}',
        'content' => '«{item}» caducó el {date} y se ha eliminado de tu cuenta.',
    ],
    'data_export_ready' => [
        'title' => 'Tus datos están listos',
        'content' => 'El archivo con tus datos está listo. El enlace funciona mientras tengas la sesión iniciada en esta cuenta.',
        'download' => 'Descargar archivo',
    ],
    'email' => [
        'footer' => 'Has recibido este correo porque tienes una cuenta en {site_name}. Gestiona las notificaciones: {unsubscribe_url}',
    ],
];
