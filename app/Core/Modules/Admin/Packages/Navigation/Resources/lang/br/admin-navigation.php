<?php

return [
    'title' => 'Navegação',
    'description' => 'Esta página lista todos os itens de navegação criados no Flute',
    'reorder_hint' => 'Arraste os itens pela alça para reordená-los, ou solte um sobre outro para aninhá-lo (até três níveis). Você também pode usar as setas para cima/baixo. As alterações são salvas automaticamente.',
    'preview' => [
        'title' => 'Prévia da barra de navegação',
    ],
    'table' => [
        'title' => 'Título',
        'actions' => 'Ações',
    ],
    'buttons' => [
        'create' => 'Criar Item',
        'edit' => 'Editar',
        'delete' => 'Excluir',
        'move_up' => 'Mover para cima',
        'move_down' => 'Mover para baixo',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Item pai',
            'help' => 'Aninhe este item sob outro. Deixe vazio para um item de nível superior.',
            'none' => 'Sem pai (nível superior)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Criar Item de Navegação',
            'edit_title' => 'Editar Item de Navegação',
            'fields' => [
                'title' => [
                    'label' => 'Título',
                    'placeholder' => 'Digite o título do item',
                    'help' => 'Título do item de navegação',
                ],
                'description' => [
                    'label' => 'Descrição',
                    'placeholder' => 'Digite a descrição do item (opcional)',
                    'help' => 'Descrição opcional para o item de navegação',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Digite a URL (ex.: /home)',
                    'help' => 'Endereço do link. Deixe vazio se o item tiver filhos.',
                ],
                'new_tab' => [
                    'label' => 'Abrir em nova aba',
                    'help' => 'Funciona apenas se a URL estiver definida',
                ],
                'icon' => [
                    'label' => 'Ícone',
                    'placeholder' => 'Digite o ícone (ex.: sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Visibilidade',
                    'help' => 'Quem pode ver este item de navegação',
                    'options' => [
                        'all' => 'Todos',
                        'guests' => 'Apenas visitantes',
                        'logged_in' => 'Apenas usuários logados',
                    ],
                ],
                'visibility' => [
                    'label' => 'Tipo de Exibição',
                    'help' => 'Onde este item será exibido',
                    'options' => [
                        'all' => 'Todos',
                        'desktop' => 'Apenas desktop',
                        'mobile' => 'Apenas mobile',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Cargos',
                'help' => 'Quais cargos podem ver este item. Se nenhuma for selecionada, será visível para todos os usuários',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Tem certeza de que deseja excluir este item de navegação?',
    ],
    'messages' => [
        'url_invalid' => 'Um link começa com /, # ou https://',
        'invalid_sort_data' => 'Dados de ordenação inválidos.',
        'item_created' => 'Item de navegação criado com sucesso.',
        'item_updated' => 'Item de navegação atualizado com sucesso.',
        'item_deleted' => 'Item de navegação excluído com sucesso.',
        'item_not_found' => 'Item de navegação não encontrado.',
        'item_has_children' => 'Não é possível excluir um item com elementos filhos.',
        'reordered' => 'Ordem da navegação atualizada.',
        'parent_locked' => 'Este item está dentro de um item de menu de um cargo superior. Apenas alguém desse nível pode movê-lo para fora.',
        'delete_locked' => 'Salvo. Os itens de um cargo superior foram mantidos: :items. Apenas alguém desse nível pode excluí-los.',
        'too_deep' => 'Não salvo. «:item» contém itens de um cargo superior e, neste local, eles ficariam com mais de :levels níveis de profundidade. Coloque «:item» mais acima.',
    ],
    'empty' => [
        'title' => 'Nenhum item de navegação',
        'sub' => 'Crie itens para montar a navegação do site',
    ],
];
