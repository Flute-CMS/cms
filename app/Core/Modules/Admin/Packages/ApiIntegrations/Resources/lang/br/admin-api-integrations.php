<?php

return [
    'buttons' => [
        'edit' => 'Editar',
        'delete' => 'Excluir',
    ],
    'messages' => [
        'nothing_selected' => 'Nada selecionado',
    ],
    'oauth' => [
        'title' => [
            'list' => 'Aplicativos OAuth',
            'description' => 'Outros sites e apps onde os jogadores podem entrar com a conta deste site.',
            'create' => 'Registrar aplicativo',
            'edit' => 'Editar aplicativo',
        ],
        'empty' => 'Nenhum aplicativo OAuth ainda',
        'empty_hint' => 'Registre um app para permitir que outro site ou bot autentique seus jogadores com a conta deles aqui.',
        'buttons' => [
            'add' => 'Registrar aplicativo',
            'regenerate' => 'Substituir segredo',
        ],
        'confirms' => [
            'regenerate' => 'Substituir o segredo deste aplicativo? O antigo deixa de funcionar imediatamente.',
            'delete' => 'Excluir este aplicativo? Os jogadores não poderão mais entrar por meio dele.',
        ],
        'reveal' => [
            'title' => 'Copie o app secret agora',
            'text' => 'O secret de ":name" (ID :client_id) é exibido apenas uma vez. Se você o perder, só será possível emitir um novo.',
        ],
        'stats' => [
            'total' => 'Aplicativos',
            'confidential' => 'Apps de servidor',
            'public' => 'Apps de navegador e celular',
        ],
        'type' => [
            'confidential' => 'App de servidor',
            'public' => 'App de navegador ou celular',
        ],
        'grants' => [
            'authorization_code' => 'Autenticar jogadores',
            'refresh_token' => 'Manter a sessão ativa',
            'client_credentials' => 'Funcionar sozinho, sem um jogador',
        ],
        'scopes' => [
            'openid' => 'Saber quem entrou',
            'profile' => 'Ver o nome e o avatar',
            'email' => 'Ver o endereço de e-mail',
        ],
        'fields' => [
            'name' => [
                'label' => 'Nome do aplicativo',
                'placeholder' => 'Site do clã',
                'help' => 'Os jogadores veem este nome quando o app pede para autenticá-los.',
            ],
            'client_id' => [
                'label' => 'ID do aplicativo',
            ],
            'type' => [
                'label' => 'Tipo',
            ],
            'scopes' => [
                'label' => 'O que o app pode acessar',
                'help' => 'O jogador vê esta lista e concorda com ela ao entrar.',
            ],
            'grants' => [
                'label' => 'O que o app pode fazer com a autenticação',
                'help' => 'Altere apenas se o desenvolvedor do app pedir. Funcionar sem um jogador é exclusivo para apps de servidor.',
            ],
            'redirect_uris' => [
                'label' => 'Endereços de retorno',
                'help' => 'Para onde o jogador vai após entrar. O desenvolvedor do app fornece esses endereços. Digite um endereço e pressione Enter; a autenticação para qualquer outro endereço é recusada.',
            ],
            'confidential' => [
                'label' => 'Tipo de aplicativo',
                'server' => 'Site ou bot em um servidor',
                'public' => 'App de navegador ou celular',
                'help' => 'Um site ou bot em um servidor recebe uma senha secreta, exibida uma única vez após salvar. Um app de navegador ou celular não consegue guardar um segredo, então não recebe nenhum.',
            ],
            'created_at' => [
                'label' => 'Criado',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Adicione pelo menos um endereço de retorno, começando com https://.',
            'created' => 'Aplicativo registrado. Copie o segredo agora, ele é exibido apenas uma vez.',
            'created_public' => 'Aplicativo registrado.',
            'updated' => 'Aplicativo atualizado.',
            'deleted' => 'Aplicativo excluído.',
            'not_found' => 'Aplicativo não encontrado.',
            'secret_rotated' => 'Segredo substituído. Copie-o agora, ele é exibido apenas uma vez.',
            'public_no_secret' => 'Apps de navegador e celular não têm segredo para substituir.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'O site avisa outro serviço quando algo acontece aqui (um pagamento, um novo jogador), para que ele possa reagir: postar no Discord, conceder uma recompensa.',
            'create' => 'Adicionar webhook',
            'edit' => 'Editar webhook',
        ],
        'empty' => 'Nenhum webhook ainda',
        'empty_hint' => 'Adicione um endereço e escolha quais eventos reportar a ele.',
        'buttons' => [
            'add' => 'Adicionar webhook',
            'test' => 'Enviar um teste',
            'pause' => 'Pausar',
            'resume' => 'Retomar',
            'rotate' => 'Substituir chave de assinatura',
        ],
        'alerts' => [
            'stopped' => 'Um webhook foi interrompido após falhas',
            'stopped_text' => 'O endereço falhou :count vezes seguidas, então o site parou de enviar para ele. Verifique o endereço e retome o webhook.',
            'queue_off' => 'Os webhooks não estão sendo enviados',
            'queue_off_text' => 'A fila de tarefas não está em execução, então os eventos estão se acumulando. Verifique o agendador nos diagnósticos.',
            'queue_check' => 'Abrir agendador',
        ],
        'confirms' => [
            'delete' => 'Excluir este webhook? Ele para de receber eventos imediatamente.',
            'rotate' => 'Substituir a chave de assinatura? A antiga deixa de funcionar imediatamente, então atualize seu serviço.',
        ],
        'reveal' => [
            'title' => 'Copie a chave de assinatura agora',
            'text' => 'A chave de :url é exibida apenas uma vez. Seu serviço a usa para verificar se uma requisição veio deste site.',
        ],
        'stats' => [
            'total' => 'Endereços',
            'active' => 'Ativo',
            'paused' => 'Pausado',
        ],
        'status' => [
            'active' => 'Ativo',
            'paused' => 'Pausado',
            'failing' => 'Falhando',
            'failing_hint' => 'Falhas de entrega seguidas: :count. Um sucesso reinicia o contador.',
        ],
        'groups' => [
            'everything' => 'Feed completo',
            'players' => 'Jogadores',
            'payments' => 'Pagamentos e compras',
            'moderation' => 'Moderação e comentários',
        ],
        'failures_count' => ':count falha|:count falhas',
        'http' => [
            'no_response' => 'sem resposta',
            '2xx' => 'aceito',
            '3xx' => 'redirecionamento, webhooks não o seguem',
            '4xx' => 'o endereço rejeitou a requisição',
            '5xx' => 'erro no lado que recebe',
            401 => 'autorização necessária',
            403 => 'acesso negado',
            404 => 'endereço não encontrado, verifique a URL',
            405 => 'o endereço rejeita essas requisições, verifique a URL',
            410 => 'endereço removido',
            413 => 'mensagem grande demais',
            429 => 'excesso de requisições',
        ],
        'http_short' => [
            'ok' => 'Aceito',
            'redirect' => 'Redirecionamento',
            'rejected' => 'Rejeitado',
            'server_error' => 'Erro do servidor',
            'no_response' => 'Sem resposta',
        ],
        'events' => [
            'all' => 'Todos os eventos, incluindo os futuros',
            'webhook_test' => 'Teste de webhook',
            'user_registered' => 'Um novo jogador se registrou',
            'user_updated' => 'Um jogador alterou o perfil',
            'payment_completed' => 'Um pagamento foi aprovado',
            'payment_refunded' => 'Um pagamento foi reembolsado, total ou parcialmente',
            'payment_dispute_opened' => 'O pagador contestou um pagamento junto ao banco',
            'payment_dispute_resolved' => 'Uma contestação de pagamento foi resolvida',
            'moderation_item_arrived' => 'Um novo registro chegou a uma fila de moderação',
            'comment_published' => 'Um comentário ficou visível para todos',
            'player_linked' => 'Uma conta de jogo foi vinculada a uma conta do site',
            'player_unlinked' => 'Uma conta de jogo foi desvinculada de uma conta do site',
            'purchase_completed' => 'Algo foi comprado com o saldo do site',
            'purchase_refunded' => 'O dinheiro de uma compra com saldo foi devolvido',
        ],
        'formats' => [
            'json' => 'Meu próprio serviço',
            'discord' => 'Canal do Discord',
        ],
        'fields' => [
            'url' => [
                'label' => 'Endereço',
                'help_json' => 'Um endereço https:// do seu serviço. O site envia os detalhes do evento para lá como JSON. Após salvar, você recebe uma chave secreta uma única vez: seu serviço a usa para verificar que a mensagem realmente veio deste site.',
                'help_json_edit' => 'Os eventos chegam aqui como JSON. A chave de assinatura foi exibida quando o webhook foi criado; emita uma nova pelo menu da linha com “Substituir chave de assinatura”.',
                'help_discord' => 'Copie no Discord: configurações do canal → Integrações → Webhooks. O site publicará uma mensagem pronta nesse canal.',
            ],
            'format' => [
                'label' => 'Onde reportar',
            ],
            'events' => [
                'label' => 'Eventos',
                'help' => 'O que reportar para este endereço.',
            ],
            'active' => [
                'label' => 'Ativo',
                'help' => 'Desative para parar de reportar por um tempo sem excluir o webhook.',
            ],
            'state' => [
                'label' => 'Estado',
            ],
            'failures' => [
                'label' => 'Falhas',
            ],
            'last_status' => [
                'label' => 'Último status',
            ],
            'created_at' => [
                'label' => 'Criado',
            ],
        ],
        'messages' => [
            'url_private' => 'O endereço precisa estar acessível pela internet. Endereços locais ou inexistentes não funcionarão.',
            'url_https' => 'Digite um endereço completo que comece com https://',
            'discord_url' => 'Um endereço de webhook do Discord é assim: https://discord.com/api/webhooks/… Copie nas configurações do canal: Integrações → Webhooks.',
            'created_unsigned' => 'Webhook adicionado.',
            'events_required' => 'Selecione pelo menos um evento.',
            'created' => 'Webhook adicionado. Copie a chave secreta agora, ela é exibida apenas uma vez.',
            'updated' => 'Webhook atualizado.',
            'secret_rotated' => 'Chave de assinatura substituída. Copie-a agora, ela é exibida apenas uma vez.',
            'deleted' => 'Webhook excluído.',
            'not_found' => 'Webhook não encontrado.',
            'resumed' => 'Webhook retomado.',
            'paused' => 'Webhook pausado.',
            'test_ok' => 'O evento de teste chegou, o endereço respondeu :status.',
            'test_failed' => 'O evento de teste não chegou: :reason',
        ],
    ],
];
