<?php

return [
    'vars' => [
        'account' => 'Conta',
        'name' => 'Nome de utilizador',
        'ip' => 'Endereço IP',
        'device' => 'Dispositivo / navegador',
        'time' => 'Data e hora',
        'amount' => 'Montante',
        'balance' => 'Saldo atual',
        'sender' => 'Remetente',
        'gateway' => 'Método de pagamento',
        'transaction_id' => 'ID da transação',
        'item' => 'Cargo ou item',
        'date' => 'Data de validade',
        'url' => 'Ligação',
    ],
    'welcome' => [
        'label' => 'Boas-vindas após o registo',
        'title' => 'Bem-vindo, {name}!',
        'content' => 'Obrigado pelo teu registo. Bem-vindo!',
    ],
    'new_device_login' => [
        'title' => 'Início de sessão num novo dispositivo',
        'content' => 'Foi detetado um início de sessão a partir de um novo dispositivo: {device} (IP: {ip}) em {time}. Se não foste tu, altera a tua palavra-passe imediatamente.',
    ],
    'password_changed' => [
        'title' => 'Palavra-passe alterada',
        'content' => 'A tua palavra-passe foi alterada em {time}. Se não fizeste esta alteração, contacta o suporte imediatamente.',
    ],
    'owner_recovered' => [
        'title' => 'Acesso de proprietário recuperado',
        'content' => 'A palavra-passe de {account} foi alterada através da verificação de ficheiro no servidor em {time}, a partir de {ip}. Se não foste tu, altera a palavra-passe e verifica quem pode editar os ficheiros do site.',
    ],
    'payment_success' => [
        'title' => 'Pagamento efetuado com sucesso',
        'content' => 'O teu pagamento de {amount} através de {gateway} foi processado. Transação: {transaction_id}.',
        'view_history' => 'Histórico de pagamentos',
    ],
    'balance_topup' => [
        'title' => 'Saldo carregado',
        'content' => 'O teu saldo foi carregado com {amount}. Saldo atual: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Reembolso de fatura',
        'title' => 'Reembolso da fatura {transaction_id}',
        'content' => 'O pagamento {transaction_id} foi reembolsado ({amount}). O valor creditado foi retirado do teu saldo.',
    ],
    'purchases_unblocked' => [
        'title' => 'As compras estão novamente disponíveis',
        'content' => 'O pagamento reembolsado está regularizado, pelo que o bloqueio de compras foi levantado.',
    ],
    'balance_transfer_received' => [
        'title' => 'Transferência recebida',
        'content' => '{sender} enviou-te {amount}.',
    ],
    'invoice_created' => [
        'title' => 'Fatura criada',
        'content' => 'Foi criada uma fatura de {amount} através de {gateway}. Conclui o pagamento para carregares o teu saldo.',
        'pay_now' => 'Pagar agora',
    ],
    'email_verified' => [
        'title' => 'Email confirmado',
        'content' => 'O teu endereço de email foi verificado. Todas as funcionalidades estão agora disponíveis.',
    ],
    'grant_expiring' => [
        'label' => 'Uma compra está prestes a expirar',
        'title' => 'Expira em breve: {item}',
        'content' => '«{item}» está ativo até {date}. Renova-o para manteres o acesso.',
    ],
    'grant_expired' => [
        'label' => 'Uma compra expirou',
        'title' => 'Expirado: {item}',
        'content' => '«{item}» expirou em {date} e foi removido da tua conta.',
    ],
    'data_export_ready' => [
        'title' => 'Os teus dados estão prontos',
        'content' => 'O arquivo com os teus dados está pronto. A ligação funciona enquanto tiveres sessão iniciada nesta conta.',
        'download' => 'Transferir arquivo',
    ],
    'email' => [
        'footer' => 'Recebeste este email porque tens uma conta em {site_name}. Gere as notificações: {unsubscribe_url}',
    ],
];
