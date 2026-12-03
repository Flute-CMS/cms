<?php

return [
    'errors' => [
        'purchases_blocked' => 'As compras nesta conta estão bloqueadas porque um pagamento foi reembolsado. Recarregue para um saldo não negativo ou entre em contato com a administração.',
        'transfer_disabled' => 'As transferências de saldo estão desativadas.',
        'transfer_self' => 'Você não pode transferir saldo para si mesmo.',
        'transfer_min' => 'A transferência mínima é :min.',
        'transfer_max' => 'A transferência máxima é :max.',
        'transfer_daily' => 'O limite de transferência de 24 horas foi atingido. Ainda disponível: :left.',
        'insufficient' => 'Saldo insuficiente.',
        'code_2fa' => 'Código de dois fatores incorreto.',
        'amount_invalid' => 'Insira o valor a transferir.',
        'recipient_not_found' => 'Destinatário não encontrado.',
        'too_many' => 'Muitas tentativas. Aguarde um minuto.',
    ],
    'history' => [
        'chargeback' => 'Estorno da fatura :tx',
        'refund' => 'Reembolso da fatura :tx',
        'dispute_won' => 'Disputa da fatura :tx ganha, valor devolvido',
        'transfer_out' => 'Transferência para :name',
        'transfer_in' => 'Transferência de :name',
    ],
    'chargeback' => [
        'admin_opened' => 'O banco abriu uma disputa sobre o pagamento :tx. Nada debitado ainda (ou :amount, se o débito na abertura estiver ativado).',
        'admin_won' => 'Disputa do pagamento :tx ganha. :amount devolvido, bloqueio de compras removido.',
        'admin_title' => 'Estorno: :name',
        'admin_blocked' => 'O pagamento :tx foi reembolsado, :amount debitado. O saldo ficou negativo, então as compras estão bloqueadas até que seja regularizado.',
        'admin_recorded' => 'O pagamento :tx foi reembolsado, :amount debitado. O saldo permaneceu não negativo, então as compras não foram bloqueadas.',
        'ban_reason' => 'Estorno do pagamento :tx',
    ],
    'transfer' => [
        'title' => 'Transferir saldo',
        'button' => 'Transferir',
        'menu_item' => 'Transferir saldo',
        'recipient' => 'Destinatário',
        'recipient_placeholder' => 'Login, ID ou link do perfil',
        'amount' => 'Valor',
        'code' => 'Código do app 2FA',
        'fee_hint' => 'Uma taxa de :percent% é cobrada sobre o valor.',
        'submit' => 'Transferir',
        'success' => 'Enviado :amount para :name.',
    ],
];
