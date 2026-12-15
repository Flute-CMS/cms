<?php

return [
    'title' => 'Denúncias e solicitações',
    'description' => 'Tudo o que aguarda um moderador: denúncias, solicitações, inscrições e conteúdo em análise',
    'open_desk' => 'Central de moderação',
    'columns' => [
        'item' => 'Item',
        'author' => 'De',
        'state' => 'Estado',
        'age' => 'Quando',
        'claim' => 'Atendido por',
    ],
    'claim' => [
        'free' => 'Não atribuído',
        'taken' => 'Em andamento',
        'mine' => 'Meus',
    ],
    'urgent' => 'Urgente',
    'waiting' => 'Aguardando',
    'empty' => [
        'items' => 'Nada por aqui, tudo em dia.',
        'no_sources_title' => 'Nenhuma fila ainda',
        'no_sources_text' => 'Esta lista é preenchida quando você instala um módulo com denúncias, solicitações ou inscrições.',
        'no_sources_action' => 'Abrir o catálogo',
        'no_access_title' => 'Sem acesso a nenhuma fila',
        'no_access_text' => 'Seu cargo não tem permissão para nenhuma fila. Peça ao dono do projeto para conceder uma.',
        'foreign_title' => 'Sem acesso a esta fila',
        'foreign_text' => 'Seu cargo não tem permissão para ela. Suas próprias filas continuam acessíveis.',
        'foreign_back' => 'Voltar às minhas filas',
    ],
    'done' => 'Concluído',
    'gone' => 'Este item já foi tratado ou não está disponível para você.',
    'bulk_done' => 'Processados: :done. Ignorados: :skipped.',
    'none_selected' => 'Selecione pelo menos um item.',
];
