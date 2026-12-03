<?php

return [
    'title' => 'Navegação',
    'description' => 'Esta página lista todos os itens de navegação criados no Flute',
    'reorder_hint' => 'Arrasta os itens pela pega para os reordenar, ou larga um sobre outro para o aninhar (até três níveis). Também podes usar as setas para cima/baixo. As alterações são guardadas automaticamente.',
    'preview' => [
        'title' => 'Pré-visualização da barra de navegação',
    ],
    'table' => [
        'title' => 'Título',
        'actions' => 'Ações',
    ],
    'buttons' => [
        'create' => 'Criar item',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
        'move_up' => 'Mover para cima',
        'move_down' => 'Mover para baixo',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Item principal',
            'help' => 'Aninha este item sob outro. Deixa vazio para um item de nível superior.',
            'none' => 'Sem item principal (nível superior)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Criar item de navegação',
            'edit_title' => 'Editar item de navegação',
            'fields' => [
                'title' => [
                    'label' => 'Título',
                    'placeholder' => 'Inserir título do item',
                    'help' => 'Título do item de navegação',
                ],
                'description' => [
                    'label' => 'Descrição',
                    'placeholder' => 'Introduz a descrição do item (opcional)',
                    'help' => 'Descrição opcional para o item de navegação',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Introduz o URL (ex.: /home)',
                    'help' => 'Endereço da ligação. Deixa vazio se o item tiver subitens.',
                ],
                'new_tab' => [
                    'label' => 'Abrir num novo separador',
                    'help' => 'Funciona apenas se o URL estiver definido',
                ],
                'icon' => [
                    'label' => 'Ícone',
                    'placeholder' => 'Introduz o ícone (ex.: sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Visibilidade',
                    'help' => 'Quem pode ver este item de navegação',
                    'options' => [
                        'all' => 'Todos',
                        'guests' => 'Apenas visitantes',
                        'logged_in' => 'Apenas com sessão iniciada',
                    ],
                ],
                'visibility' => [
                    'label' => 'Tipo de apresentação',
                    'help' => 'Onde este item será apresentado',
                    'options' => [
                        'all' => 'Todos',
                        'desktop' => 'Apenas computador',
                        'mobile' => 'Apenas telemóvel',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Cargos',
                'help' => 'Que cargos podem ver este item. Se nenhum for selecionado, fica visível para todos os utilizadores',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Tens a certeza de que queres eliminar este item de navegação?',
    ],
    'messages' => [
        'url_invalid' => 'Uma ligação começa por /, # ou https://',
        'invalid_sort_data' => 'Dados de ordenação inválidos.',
        'item_created' => 'Item de navegação criado.',
        'item_updated' => 'Item de navegação atualizado.',
        'item_deleted' => 'Item de navegação eliminado.',
        'item_not_found' => 'Item de navegação não encontrado.',
        'item_has_children' => 'Não é possível eliminar um item com subitens.',
        'reordered' => 'Ordem de navegação atualizada.',
        'parent_locked' => 'Este item está dentro de um item de menu de um cargo superior. Só alguém desse nível o pode mover para fora.',
        'delete_locked' => 'Guardado. Os itens de um cargo superior foram mantidos: :items. Só alguém desse nível os pode eliminar.',
        'too_deep' => 'Não guardado. «:item» contém itens de um cargo superior e, nesta posição, ficariam a mais de :levels níveis de profundidade. Coloca «:item» mais acima.',
    ],
    'empty' => [
        'title' => 'Sem itens de navegação',
        'sub' => 'Cria itens para construir a navegação do site',
    ],
];
