<?php

return [
    'title' => 'Denúncias e pedidos',
    'description' => 'Tudo o que aguarda um moderador: denúncias, pedidos, candidaturas e conteúdo em revisão',
    'open_desk' => 'Secretaria de moderação',
    'columns' => [
        'item' => 'Item',
        'author' => 'De',
        'state' => 'Estado',
        'age' => 'Quando',
        'claim' => 'Tratado por',
    ],
    'claim' => [
        'free' => 'Não atribuído',
        'taken' => 'Em curso',
        'mine' => 'Meus',
    ],
    'urgent' => 'Urgente',
    'waiting' => 'A aguardar',
    'empty' => [
        'items' => 'Nada aqui, está tudo em dia.',
        'no_sources_title' => 'Ainda sem filas',
        'no_sources_text' => 'Esta lista enche-se assim que instalares um módulo com denúncias, pedidos ou candidaturas.',
        'no_sources_action' => 'Abrir o catálogo',
        'no_access_title' => 'Sem acesso a nenhuma fila',
        'no_access_text' => 'O teu cargo não tem permissão para nenhuma fila. Pede ao proprietário do projeto que conceda uma.',
        'foreign_title' => 'Sem acesso a esta fila',
        'foreign_text' => 'O teu cargo não tem permissão para ela. As tuas próprias filas continuam acessíveis.',
        'foreign_back' => 'Voltar às minhas filas',
    ],
    'done' => 'Concluído',
    'gone' => 'Este item já foi tratado ou não está disponível para ti.',
    'bulk_done' => 'Processados: :done. Ignorados: :skipped.',
    'none_selected' => 'Seleciona pelo menos um item.',
];
