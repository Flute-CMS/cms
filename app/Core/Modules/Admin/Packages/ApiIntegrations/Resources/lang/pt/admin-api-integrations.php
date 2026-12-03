<?php

return [
    'buttons' => [
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ],
    'messages' => [
        'nothing_selected' => 'Nada selecionado',
    ],
    'oauth' => [
        'title' => [
            'list' => 'Aplicações OAuth',
            'description' => 'Outros sites e aplicações onde os jogadores podem iniciar sessão com a conta deste site.',
            'create' => 'Registar aplicação',
            'edit' => 'Editar aplicação',
        ],
        'empty' => 'Ainda não há aplicações OAuth',
        'empty_hint' => 'Registe uma aplicação para permitir que outro site ou bot autentique os teus jogadores com a conta deles aqui.',
        'buttons' => [
            'add' => 'Registar aplicação',
            'regenerate' => 'Substituir segredo',
        ],
        'confirms' => [
            'regenerate' => 'Substituir o segredo desta aplicação? O antigo deixa de funcionar imediatamente.',
            'delete' => 'Eliminar esta aplicação? Os jogadores deixarão de conseguir iniciar sessão através dela.',
        ],
        'stats' => [
            'total' => 'Aplicações',
            'confidential' => 'Aplicações de servidor',
            'public' => 'Aplicações de navegador e móveis',
        ],
        'type' => [
            'confidential' => 'Aplicação de servidor',
            'public' => 'Aplicação de navegador ou móvel',
        ],
        'grants' => [
            'authorization_code' => 'Iniciar sessão dos jogadores',
            'refresh_token' => 'Manter a sessão iniciada',
            'client_credentials' => 'Funcionar sozinha, sem um jogador',
        ],
        'scopes' => [
            'openid' => 'Saber quem iniciou sessão',
            'profile' => 'Ver o nome e o avatar',
            'email' => 'Ver o endereço de e-mail',
        ],
        'fields' => [
            'name' => [
                'label' => 'Nome da aplicação',
                'placeholder' => 'Site do clã',
                'help' => 'Os jogadores veem este nome quando a aplicação pede para iniciar sessão.',
            ],
            'client_id' => [
                'label' => 'ID da aplicação',
            ],
            'type' => [
                'label' => 'Tipo',
            ],
            'scopes' => [
                'label' => 'O que a aplicação pode aceder',
                'help' => 'O jogador vê esta lista e aceita-a ao iniciar sessão.',
            ],
            'grants' => [
                'label' => 'O que a aplicação pode fazer com o início de sessão',
                'help' => 'Altera apenas se o programador da aplicação pedir. Funcionar sem um jogador é só para aplicações de servidor.',
            ],
            'redirect_uris' => [
                'label' => 'Endereços de retorno',
                'help' => 'Onde o jogador fica após iniciar sessão. O programador da aplicação fornece-os. Escreve um endereço e prime Enter; o início de sessão para qualquer outro endereço é recusado.',
            ],
            'confidential' => [
                'label' => 'Tipo de aplicação',
                'server' => 'Site ou bot num servidor',
                'public' => 'Aplicação de navegador ou móvel',
                'help' => 'Um site ou bot num servidor recebe uma palavra-passe secreta, mostrada uma única vez após guardar. Uma aplicação de navegador ou móvel não consegue guardar um segredo, por isso não recebe nenhum.',
            ],
            'created_at' => [
                'label' => 'Criada',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Adiciona pelo menos um endereço de retorno, começando por https://.',
            'created' => 'Aplicação registada. Copia o segredo agora, só é mostrado uma vez.',
            'created_public' => 'Aplicação registada.',
            'updated' => 'Aplicação atualizada.',
            'deleted' => 'Aplicação eliminada.',
            'not_found' => 'Aplicação não encontrada.',
            'secret_rotated' => 'Segredo substituído. Copia-o agora, só é mostrado uma vez.',
            'public_no_secret' => 'As aplicações de navegador e móveis não têm segredo para substituir.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'O site avisa outro serviço quando algo acontece aqui (um pagamento, um novo jogador), para que possa reagir: publicar no Discord, dar uma recompensa.',
            'create' => 'Adicionar webhook',
            'edit' => 'Editar webhook',
        ],
        'empty' => 'Ainda não há webhooks',
        'empty_hint' => 'Adiciona um endereço e escolhe que eventos reportar a ele.',
        'buttons' => [
            'add' => 'Adicionar webhook',
            'pause' => 'Pausar',
            'resume' => 'Retomar',
        ],
        'alerts' => [
            'stopped' => 'Um webhook parou após falhas',
            'stopped_text' => 'O endereço falhou :count vezes seguidas, por isso o site deixou de lhe enviar. Verifica o endereço e retoma o webhook.',
            'queue_off' => 'Os webhooks não estão a ser enviados',
            'queue_off_text' => 'A fila de tarefas não está a funcionar, por isso os eventos estão a acumular-se. Verifica o agendador nos diagnósticos.',
            'queue_check' => 'Abrir agendador',
        ],
        'confirms' => [
            'delete' => 'Eliminar este webhook? Deixa de receber eventos imediatamente.',
        ],
        'stats' => [
            'total' => 'Endereços',
            'active' => 'Ativo',
            'paused' => 'Em pausa',
        ],
        'status' => [
            'active' => 'Ativo',
            'paused' => 'Em pausa',
        ],
        'events' => [
            'all' => 'Todos os eventos, incluindo os futuros',
            'user_registered' => 'Um novo jogador registou-se',
            'user_updated' => 'Um jogador alterou o perfil',
            'payment_completed' => 'Um pagamento foi concluído',
            'payment_refunded' => 'Um pagamento foi reembolsado, total ou parcialmente',
            'payment_dispute_opened' => 'O pagador contestou um pagamento junto do banco',
            'payment_dispute_resolved' => 'Uma contestação de pagamento foi resolvida',
            'moderation_item_arrived' => 'Chegou um novo registo a uma fila de moderação',
            'comment_published' => 'Um comentário ficou visível para todos',
            'player_linked' => 'Uma conta de jogo foi associada a uma conta do site',
            'player_unlinked' => 'Uma conta de jogo foi desassociada de uma conta do site',
            'purchase_completed' => 'Foi comprado algo com o saldo do site',
            'purchase_refunded' => 'O dinheiro de uma compra com saldo foi devolvido',
        ],
        'formats' => [
            'json' => 'O meu próprio serviço',
            'discord' => 'Canal do Discord',
        ],
        'fields' => [
            'url' => [
                'label' => 'Endereço',
                'help_json' => 'Um endereço https:// do teu serviço. O site envia os detalhes do evento para lá em JSON. Depois de guardares, recebes uma chave secreta uma única vez: o teu serviço usa-a para verificar que a mensagem veio mesmo deste site.',
                'help_discord' => 'Copia-o no Discord: definições do canal → Integrações → Webhooks. O site publica uma mensagem pronta nesse canal.',
            ],
            'format' => [
                'label' => 'Onde reportar',
            ],
            'events' => [
                'label' => 'Eventos',
                'help' => 'O que reportar a este endereço.',
            ],
            'active' => [
                'label' => 'Ativo',
                'help' => 'Desativa para parar de reportar durante um tempo sem eliminar o webhook.',
            ],
            'failures' => [
                'label' => 'Falhas',
            ],
            'last_status' => [
                'label' => 'Último estado',
            ],
            'created_at' => [
                'label' => 'Criado',
            ],
        ],
        'messages' => [
            'discord_url' => 'Um endereço de webhook do Discord tem o formato https://discord.com/api/webhooks/… Copia-o das definições do canal: Integrações → Webhooks.',
            'created_unsigned' => 'Webhook adicionado.',
            'events_required' => 'Seleciona pelo menos um evento.',
            'created' => 'Webhook adicionado. Copia agora a chave secreta, só é mostrada uma vez.',
            'updated' => 'Webhook atualizado.',
            'deleted' => 'Webhook eliminado.',
            'not_found' => 'Webhook não encontrado.',
            'resumed' => 'Webhook retomado.',
            'paused' => 'Webhook em pausa.',
        ],
    ],
];
