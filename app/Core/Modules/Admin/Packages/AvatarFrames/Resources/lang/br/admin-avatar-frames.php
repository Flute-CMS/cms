<?php

return [
    'title' => [
        'list' => 'Molduras de avatar',
        'description' => 'Sobreposições decorativas que os usuários podem equipar ao redor do avatar.',
        'create' => 'Adicionar moldura',
        'edit' => 'Editar moldura',
    ],
    'kinds' => [
        'packs_tab' => 'Pacotes',
        'frame' => [
            'tab' => 'Molduras de avatar',
            'title' => 'Molduras de avatar',
            'description' => 'Sobreposições decorativas que os usuários podem equipar ao redor do avatar.',
            'create' => 'Adicionar moldura',
            'edit' => 'Editar moldura',
            'image_help' => 'Um PNG com centro transparente que decora a borda do avatar.',
        ],
        'profile_frame' => [
            'tab' => 'Molduras de perfil',
            'title' => 'Molduras de perfil',
            'description' => 'Decoração ao redor de todo o cartão de perfil; ela ultrapassa as bordas do cartão.',
            'create' => 'Adicionar moldura de perfil',
            'edit' => 'Editar moldura de perfil',
            'image_help' => 'Um PNG/WebP/SVG quadrado com centro transparente, fatiado 3×3: os cantos nunca escalam e o meio das bordas se repete, então se ajusta a um cartão de qualquer altura. Mantenha a arte no terço externo de cada lado.',
        ],
        'effect' => [
            'tab' => 'Efeitos',
            'title' => 'Efeitos de perfil',
            'description' => 'Uma animação que é reproduzida sobre o cartão de perfil.',
            'create' => 'Adicionar efeito',
            'edit' => 'Editar efeito',
            'image_help' => 'Um APNG/GIF/WebP animado do tamanho de um cartão de perfil.',
        ],
        'nick_style' => [
            'tab' => 'Estilos de nome',
            'title' => 'Estilos de nome',
            'description' => 'Como um nome de exibição aparece: gradiente, brilho, animação, fonte.',
            'create' => 'Adicionar estilo',
            'edit' => 'Editar estilo',
        ],
    ],
    'empty' => 'Nada aqui ainda.',
    'empty_hint' => 'Adicione seu próprio item ou instale um pacote pronto.',
    'empty_packs' => 'Instalar um pacote',
    'empty_hint_nick' => 'Adicione o primeiro estilo de apelido.',
    'unpaid' => [
        'title' => 'Itens pagos não podem ser comprados',
        'text' => 'Os itens são comprados com o saldo, e ainda não há como recarregá-lo: nenhum método de pagamento está conectado.',
        'action' => 'Conectar pagamentos',
    ],
    'hub' => [
        'title' => 'Cosméticos',
    ],
    'buttons' => [
        'add' => 'Adicionar',
        'edit' => 'Editar',
        'delete' => 'Excluir',
        'toggle' => 'Ativar / desativar',
    ],
    'confirms' => [
        'delete' => 'Excluir? Os usuários que o equiparam vão perdê-lo.',
    ],
    'stats' => [
        'total' => 'Total',
        'active' => 'Ativo',
        'inactive' => 'Inativo',
        'sales' => 'Vendas',
        'revenue' => 'Receita',
    ],
    'status' => [
        'active' => 'Ativo',
        'inactive' => 'Inativo',
        'no_file' => 'Arquivo não enviado',
    ],
    'price' => [
        'free' => 'Grátis',
    ],
    'fields' => [
        'name' => [
            'label' => 'Nome',
            'placeholder' => 'Por exemplo, moldura Dourada',
        ],
        'image' => [
            'label' => 'Imagem',
            'help' => 'Um PNG com centro transparente que decora a borda do avatar.',
        ],
        'preview' => [
            'label' => 'Prévia',
            'hint' => 'Como o nome aparece no tema escuro e no tema claro do site. O azul representa a cor de um cargo: ela permanece quando o estilo não define uma cor própria.',
        ],
        'slug' => [
            'label' => 'Código',
            'help' => 'Preenchido a partir do nome automaticamente. Letras latinas, dígitos e hífens; no site ele se torna a classe .nick-style--code.',
        ],
        'css' => [
            'label' => 'CSS próprio',
            'help' => 'Para quem entende de CSS. Use declarações simples (color: …; text-shadow: …) ou regras com “&” para o próprio nome: & { … }, &::before { … }, @keyframes, @media. Qualquer outra coisa é descartada. A cor do nome do usuário é currentColor; altere o preenchimento com -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Fonte',
            'inherit' => 'Padrão do site',
        ],
        'sort' => [
            'label' => 'Ordem',
            'help' => 'Números menores aparecem primeiro na lista.',
        ],
        'price' => [
            'label' => 'Preço',
            'help' => '0 = grátis para todos. Caso contrário, é comprado com saldo ou concedido por um admin.',
        ],
        'owners' => [
            'label' => 'Proprietários',
        ],
        'revenue' => [
            'label' => 'Receita',
        ],
        'active' => [
            'label' => 'Ativo',
            'help' => 'Itens inativos permanecem no catálogo, mas não podem ser equipados.',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'look' => [
            'label' => 'Aparência',
            'color' => 'Uma cor',
            'gradient' => 'Gradiente',
            'animation' => 'Animação',
            'custom' => 'CSS próprio',
        ],
        'solid_color' => [
            'label' => 'Cor do nome',
        ],
        'grad_from' => [
            'label' => 'Cor inicial',
        ],
        'grad_to' => [
            'label' => 'Cor final',
        ],
        'grad_dir' => [
            'label' => 'Direção',
            'right' => '→ Direita',
            'down' => '↓ Baixo',
            'diagonal' => '↘ Diagonal',
        ],
        'anim' => [
            'label' => 'Qual animação',
            'shimmer' => 'Brilho',
            'pulse' => 'Resplendor',
            'rainbow' => 'Arco-íris',
        ],
        'anim_color' => [
            'label' => 'Cor principal',
        ],
        'anim_color2' => [
            'label' => 'Cor de destaque',
        ],
        'more' => [
            'hint' => 'CSS próprio, código e ordem na lista',
        ],
        'created_at' => [
            'label' => 'Criado',
        ],
    ],
    'grant' => [
        'user' => 'Jogador',
        'grant' => [
            'title' => 'Conceder a um jogador',
            'description' => 'O jogador pode usar “:name” sem comprá-lo.',
            'submit' => 'Conceder',
        ],
        'revoke' => [
            'title' => 'Retirar de um jogador',
            'description' => 'O jogador perde “:name”; um item pago que ele estava usando é removido.',
            'submit' => 'Retirar',
        ],
        'no_user' => 'Escolha um jogador.',
        'granted' => 'Concedido: :name.',
        'revoked' => 'Item retirado.',
        'not_owned' => 'O jogador não possui este item.',
    ],
    'missing' => [
        'text' => 'Sem arquivo para :count destes, então os jogadores não veem nada. Baixe os arquivos na aba Packs.',
        'action' => 'Abrir Packs',
    ],
    'ai' => [
        'title' => 'Gerar com IA',
        'hint' => 'Descreva um estilo e a Flute AI sugere variantes',
        'prompt' => 'Estilo desejado',
        'placeholder' => 'Por exemplo: violeta neon com um brilho',
        'colors' => 'Cores (opcional)',
        'add_color' => 'Cor',
        'remove_color' => 'Remover cor',
        'generate' => 'Gerar',
        'again' => 'Mais variantes',
        'refine' => 'Refinar',
        'refine_placeholder' => 'Por exemplo: deixe mais claro',
        'busy' => 'A Flute AI está trabalhando nas variantes…',
        'pick' => 'Escolha uma variante para preencher os campos abaixo e depois defina o preço e o restante como de costume.',
        'picked' => 'Variante copiada para o formulário. Revise o CSS e salve.',
        'halo' => 'Um contorno foi adicionado para que o nome fique legível nos dois temas.',
        'prompt_required' => 'Descreva o estilo desejado.',
        'failed' => 'Não foi possível gerar agora. Tente novamente em instantes.',
        'nothing_safe' => 'Nenhuma variante passou nas verificações de segurança e legibilidade. Tente novamente ou reformule o pedido.',
    ],
    'messages' => [
        'nothing_selected' => 'Nada selecionado',
        'created' => 'Adicionado.',
        'updated' => 'Salvo.',
        'deleted' => 'Excluído.',
        'not_found' => 'Não encontrado.',
        'name_required' => 'O nome é obrigatório.',
        'image_required' => 'Uma imagem é obrigatória.',
        'image_invalid' => 'Envie uma imagem ou cole um link para ela.',
        'slug_invalid' => 'Apenas letras latinas, dígitos e hífens.',
        'slug_taken' => 'Este código já está em uso.',
        'css_too_long' => 'O CSS é muito longo.',
        'css_empty' => 'Nada restou do CSS após a verificação. Revise os seletores e as propriedades.',
        'look_not_built' => 'O estilo não foi gerado. Escolha o visual novamente ou recarregue a página.',
        'font_invalid' => 'Fonte desconhecida.',
    ],
];
