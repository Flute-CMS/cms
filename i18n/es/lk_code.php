<?php

return [
    'title' => 'Recargar con un código: :gateway',
    'desc' => 'Introduce el código que compraste al proveedor de pago. El importe abonado depende del código.',
    'desc_shop' => 'Compra un código en la ventana de abajo y luego introdúcelo en el campo inferior. El importe abonado depende del código.',
    'field' => 'Código',
    'submit' => 'Canjear código',
    'credited' => 'Código aceptado, tu saldo se ha recargado.',
    'closed' => 'La recarga con códigos no está disponible ahora mismo.',
    'too_many' => 'Demasiados intentos con códigos. Vuelve a intentarlo en una hora.',
    'bad_format' => 'El código está mal escrito: solo letras latinas, dígitos, «-» y «_».',
    'busy' => 'Este código ya se está comprobando. Espera unos segundos.',
    'used' => 'Este código ya se ha abonado.',
    'delayed' => 'El código se aceptó pero el abono no se completó. Contacta con soporte; el pago se puede localizar por el código.',
    'config_fee' => 'Un método de pago con código no debe tener comisión: el código fija la suma total. Elimina la comisión y luego actívalo.',
    'config_currency' => 'Vincula la moneda :currency a este método de pago: los importes de los códigos se cuentan en ella. No se puede activar sin ella.',
];
