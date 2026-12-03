<?php

return [
    'errors' => [
        'purchases_blocked' => 'As compras nesta conta estão bloqueadas porque um pagamento foi reembolsado. Carrega o saldo para um valor não negativo ou contacta a administração.',
        'transfer_disabled' => 'As transferências de saldo estão desativadas.',
        'transfer_self' => 'Não podes transferir saldo para ti próprio.',
        'transfer_min' => 'A transferência mínima é :min.',
        'transfer_max' => 'A transferência máxima é :max.',
        'transfer_daily' => 'Atingiste o limite de transferências de 24 horas. Ainda disponível: :left.',
        'insufficient' => 'Saldo insuficiente.',
        'code_2fa' => 'Código de dois fatores incorreto.',
        'amount_invalid' => 'Introduz o valor a transferir.',
        'recipient_not_found' => 'Destinatário não encontrado.',
        'too_many' => 'Demasiadas tentativas. Aguarda um minuto.',
    ],
    'history' => [
        'chargeback' => 'Estorno da fatura :tx',
        'refund' => 'Reembolso da fatura :tx',
        'dispute_won' => 'Contestação da fatura :tx ganha, valor devolvido',
        'transfer_out' => 'Transferência para :name',
        'transfer_in' => 'Transferência de :name',
    ],
    'chargeback' => [
        'admin_opened' => 'O banco abriu uma contestação no pagamento :tx. Ainda nada foi debitado (ou :amount, se o débito na abertura estiver ativo).',
        'admin_won' => 'Contestação do pagamento :tx ganha. :amount devolvido, bloqueio de compras levantado.',
        'admin_title' => 'Estorno: :name',
        'admin_blocked' => 'O pagamento :tx foi reembolsado, :amount debitado. O saldo ficou negativo, por isso as compras estão bloqueadas até ser regularizado.',
        'admin_recorded' => 'O pagamento :tx foi reembolsado, :amount debitado. O saldo manteve-se não negativo, por isso as compras não foram bloqueadas.',
        'ban_reason' => 'Estorno do pagamento :tx',
    ],
    'transfer' => [
        'title' => 'Transferir saldo',
        'button' => 'Transferir',
        'menu_item' => 'Transferir saldo',
        'recipient' => 'Destinatário',
        'recipient_placeholder' => 'Login, ID ou link do perfil',
        'amount' => 'Valor',
        'code' => 'Código da app 2FA',
        'fee_hint' => 'É cobrada uma taxa de :percent% sobre o valor.',
        'submit' => 'Transferir',
        'success' => 'Enviado :amount para :name.',
    ],
];
