<?php

return [
    'title' => 'Rodapé',
    'description' => 'Gerenciar itens do rodapé e links sociais',
    'tabs' => [
        'main_elements' => 'Itens Principais',
        'social' => 'Redes Sociais',
    ],
    'table' => [
        'title' => 'Título',
        'icon' => 'Ícone',
        'url' => 'URL',
        'actions' => 'Ações',
    ],
    'sections' => [
        'main_links' => [
            'title' => 'Links Principais',
            'description' => 'Esta página lista todos os itens de rodapé criados no Flute',
        ],
        'social_links' => [
            'title' => 'Links Sociais do Rodapé',
            'description' => 'Esta página lista todas as redes sociais exibidas no rodapé do site',
        ],
    ],
    'buttons' => [
        'create' => 'Criar',
        'edit' => 'Editar',
        'delete' => 'Excluir',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => 'Criar item do rodapé',
            'edit_title' => 'Editar item do rodapé',
            'fields' => [
                'title' => [
                    'label' => 'Título',
                    'placeholder' => 'Introduza o título do item',
                    'help' => 'Título do item do rodapé',
                ],
                'icon' => [
                    'label' => 'Ícone',
                    'placeholder' => 'Introduza o ícone (ex.: sl.linear.home)',
                    'help' => 'Identificador do ícone (opcional)',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Introduza o URL (ex.: /contact)',
                    'help' => 'Endereço do link. Deixe vazio se o item tiver subitens.',
                ],
                'new_tab' => [
                    'label' => 'Abrir em uma nova aba',
                    'help' => 'Funciona apenas se o URL estiver definido',
                ],
            ],
        ],
        'social' => [
            'create_title' => 'Criar rede social',
            'edit_title' => 'Editar rede social',
            'fields' => [
                'name' => [
                    'label' => 'Nome',
                    'placeholder' => 'Introduza o nome da rede social',
                    'help' => 'Nome da rede social (ex.: Discord)',
                ],
                'icon' => [
                    'label' => 'Ícone',
                    'placeholder' => 'Introduza o ícone (ex.: si.brands.discord)',
                    'help' => 'Identificador do ícone, ex.: "si.brands.discord"',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Digite a URL (ex: https://discord.gg/yourpage)',
                    'help' => 'Link para sua página de rede social',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Tem a certeza de que quer eliminar este item do rodapé?',
        'delete_social' => 'Tem a certeza de que quer eliminar esta rede social?',
    ],
    'messages' => [
        'url_invalid' => 'Um link começa por /, # ou https://',
        'url_required' => 'O link é obrigatório',
        'invalid_sort_data' => 'Dados de ordenação inválidos.',
        'item_created' => 'Item de rodapé criado com sucesso.',
        'item_updated' => 'Item de rodapé atualizado com sucesso.',
        'item_deleted' => 'Item de rodapé excluído com sucesso.',
        'item_not_found' => 'Item de rodapé não encontrado.',
        'social_created' => 'Rede social criada.',
        'social_updated' => 'Rede social atualizada.',
        'social_deleted' => 'Rede social eliminada.',
        'social_not_found' => 'Rede social não encontrada.',
        'item_has_children' => 'Não é possível eliminar o item do rodapé porque tem subitens.',
    ],
    'empty' => [
        'title' => 'Sem itens no rodapé',
        'sub' => 'Crie itens para apresentar no rodapé do site',
        'socials' => [
            'title' => 'Sem links sociais',
            'sub' => 'Adicione links para as suas redes sociais',
        ],
    ],
    'position' => 'Ordem',
    'nothing_selected' => 'Nada selecionado.',
    'items_tab' => 'Itens principais',
    'socials_tab' => 'Redes sociais',
    'add_item' => 'Adicionar item',
    'add_social' => 'Adicionar rede social',
    'reorder_note_title' => 'Arraste para reordenar',
    'reorder_note_text' => 'Arraste os itens pela pega para alterar a ordem ou largue um sobre outro para o aninhar (até dois níveis). As alterações são guardadas automaticamente.',
    'tree_empty' => 'Ainda não há itens no rodapé. Use "Adicionar item" para criar um.',
    'preview' => [
        'title' => 'Pré-visualização do rodapé',
    ],
];
