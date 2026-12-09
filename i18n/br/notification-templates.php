<?php

return [
    'vars' => [
        'account' => 'Conta',
        'name' => 'Nome do Usuário',
        'ip' => 'Endereço IP',
        'device' => 'Dispositivo / Navegador',
        'time' => 'Data e Hora',
        'amount' => 'Valor',
        'balance' => 'Saldo Atual',
        'sender' => 'Remetente',
        'gateway' => 'Método de Pagamento',
        'transaction_id' => 'ID da Transação',
        'item' => 'Cargo ou item',
        'date' => 'Data de expiração',
        'url' => 'Link',
    ],
    'welcome' => [
        'label' => 'Boas-vindas após o cadastro',
        'title' => 'Bem-vindo, {name}!',
        'content' => 'Obrigado por se registrar. Ficamos felizes em ver você!',
    ],
    'new_device_login' => [
        'title' => 'Login em novo dispositivo',
        'content' => 'Um login a partir de um novo dispositivo foi detectado: {device} (IP: {ip}) em {time}. Se não foi você, altere sua senha imediatamente.',
    ],
    'password_changed' => [
        'title' => 'Senha alterada',
        'content' => 'Sua senha foi alterada em {time}. Se você não fez essa alteração, entre em contato com o suporte imediatamente.',
    ],
    'owner_recovered' => [
        'title' => 'Acesso do proprietário recuperado',
        'content' => 'A senha de {account} foi alterada pela verificação de arquivo no servidor em {time}, a partir de {ip}. Se não foi você, altere a senha e verifique quem pode editar os arquivos do site.',
    ],
    'payment_success' => [
        'title' => 'Pagamento realizado com sucesso',
        'content' => 'Seu pagamento de {amount} via {gateway} foi processado. Transação: {transaction_id}.',
        'view_history' => 'Histórico de pagamentos',
    ],
    'balance_topup' => [
        'title' => 'Saldo recarregado',
        'content' => 'Seu saldo foi recarregado em {amount}. Saldo atual: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Reembolso de fatura',
        'title' => 'Reembolso da fatura {transaction_id}',
        'content' => 'O pagamento {transaction_id} foi reembolsado ({amount}). O valor creditado foi retirado do seu saldo.',
    ],
    'purchases_unblocked' => [
        'title' => 'Compras disponíveis novamente',
        'content' => 'O pagamento reembolsado foi quitado, então o bloqueio de compras foi removido.',
    ],
    'balance_transfer_received' => [
        'title' => 'Transferência recebida',
        'content' => '{sender} enviou {amount} para você.',
    ],
    'invoice_created' => [
        'title' => 'Fatura criada',
        'content' => 'Uma fatura de {amount} foi criada via {gateway}. Complete o pagamento para recarregar seu saldo.',
        'pay_now' => 'Pagar agora',
    ],
    'email_verified' => [
        'title' => 'E-mail confirmado',
        'content' => 'Seu endereço de e-mail foi verificado com sucesso. Todos os recursos estão agora disponíveis.',
    ],
    'grant_expiring' => [
        'label' => 'Uma compra está prestes a expirar',
        'title' => 'Expira em breve: {item}',
        'content' => '«{item}» está ativo até {date}. Renove para manter o acesso.',
    ],
    'grant_expired' => [
        'label' => 'Uma compra expirou',
        'title' => 'Expirado: {item}',
        'content' => '«{item}» expirou em {date} e foi removido da sua conta.',
    ],
    'data_export_ready' => [
        'title' => 'Seus dados estão prontos',
        'content' => 'O arquivo com seus dados está pronto. O link funciona enquanto você estiver conectado a esta conta.',
        'download' => 'Baixar arquivo',
    ],
    'email' => [
        'footer' => 'Você recebeu este e-mail porque tem uma conta em {site_name}. Gerencie as notificações: {unsubscribe_url}',
    ],
];
