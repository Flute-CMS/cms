<?php

return [
    'errors' => [
        'purchases_blocked' => 'Las compras en esta cuenta están bloqueadas porque se reembolsó un pago. Recarga hasta un saldo no negativo o contacta con la administración.',
        'transfer_disabled' => 'Las transferencias de saldo están desactivadas.',
        'transfer_self' => 'No puedes transferirte saldo a ti mismo.',
        'transfer_min' => 'La transferencia mínima es :min.',
        'transfer_max' => 'La transferencia máxima es :max.',
        'transfer_daily' => 'Se alcanzó el límite de transferencias de 24 horas. Aún disponible: :left.',
        'insufficient' => 'Saldo insuficiente.',
        'code_2fa' => 'Código de doble factor incorrecto.',
        'amount_invalid' => 'Introduce el importe a transferir.',
        'recipient_not_found' => 'Destinatario no encontrado.',
        'too_many' => 'Demasiados intentos. Espera un minuto.',
    ],
    'history' => [
        'chargeback' => 'Contracargo de la factura :tx',
        'refund' => 'Reembolso de la factura :tx',
        'dispute_won' => 'Disputa de la factura :tx ganada, importe devuelto',
        'transfer_out' => 'Transferencia a :name',
        'transfer_in' => 'Transferencia de :name',
    ],
    'chargeback' => [
        'admin_opened' => 'El banco abrió una disputa sobre el pago :tx. Aún no se ha debitado nada (o :amount, si el débito al abrir está activado).',
        'admin_won' => 'Disputa del pago :tx ganada. :amount devuelto, bloqueo de compras levantado.',
        'admin_title' => 'Contracargo: :name',
        'admin_blocked' => 'El pago :tx se reembolsó, :amount debitado. El saldo quedó negativo, así que las compras están bloqueadas hasta que se regularice.',
        'admin_recorded' => 'El pago :tx se reembolsó, :amount debitado. El saldo se mantuvo no negativo, así que las compras no se bloquearon.',
        'ban_reason' => 'Contracargo del pago :tx',
    ],
    'transfer' => [
        'title' => 'Transferir saldo',
        'button' => 'Transferir',
        'menu_item' => 'Transferir saldo',
        'recipient' => 'Destinatario',
        'recipient_placeholder' => 'Usuario, ID o enlace del perfil',
        'amount' => 'Importe',
        'code' => 'Código de la app 2FA',
        'fee_hint' => 'Se cobra una comisión del :percent% sobre el importe.',
        'submit' => 'Transferir',
        'success' => 'Se enviaron :amount a :name.',
    ],
];
