<?php

return [
    'title' => [
        'list' => 'Molduras de avatar',
        'description' => 'Sobreposições decorativas que os utilizadores podem equipar à volta do avatar.',
        'create' => 'Adicionar moldura',
        'edit' => 'Editar moldura',
    ],
    'kinds' => [
        'packs_tab' => 'Pacotes',
        'frame' => [
            'tab' => 'Molduras de avatar',
            'title' => 'Molduras de avatar',
            'description' => 'Sobreposições decorativas que os utilizadores podem equipar à volta do avatar.',
            'create' => 'Adicionar moldura',
            'edit' => 'Editar moldura',
            'image_help' => 'Um PNG com o centro transparente que decora a borda do avatar.',
        ],
        'profile_frame' => [
            'tab' => 'Molduras de perfil',
            'title' => 'Molduras de perfil',
            'description' => 'Decoração à volta de todo o cartão de perfil; ultrapassa as bordas do cartão.',
            'create' => 'Adicionar moldura de perfil',
            'edit' => 'Editar moldura de perfil',
            'image_help' => 'Um PNG/WebP/SVG quadrado com o centro transparente, fatiado 3×3: os cantos nunca escalam e as partes centrais das bordas repetem-se, por isso adapta-se a um cartão de qualquer altura. Mantém a arte no terço exterior de cada lado.',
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
            'description' => 'O aspeto de um nome de apresentação: gradiente, brilho, animação, tipo de letra.',
            'create' => 'Adicionar estilo',
            'edit' => 'Editar estilo',
        ],
    ],
    'empty' => 'Ainda não há nada aqui.',
    'empty_hint' => 'Adiciona o teu próprio item ou instala um pacote pronto.',
    'empty_packs' => 'Instalar um pacote',
    'empty_hint_nick' => 'Adiciona o primeiro estilo de alcunha.',
    'unpaid' => [
        'title' => 'Os itens pagos não podem ser comprados',
        'text' => 'Os itens são comprados com o saldo, e ainda não há forma de o carregar: não está ligado nenhum método de pagamento.',
        'action' => 'Ligar pagamentos',
    ],
    'hub' => [
        'title' => 'Cosméticos',
    ],
    'buttons' => [
        'add' => 'Adicionar',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
        'toggle' => 'Ativar / desativar',
    ],
    'confirms' => [
        'delete' => 'Eliminar? Os utilizadores que o equiparam vão perdê-lo.',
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
        'no_file' => 'Ficheiro não carregado',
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
            'help' => 'Um PNG com o centro transparente que decora a borda do avatar.',
        ],
        'preview' => [
            'label' => 'Pré-visualização',
            'hint' => 'Como o nome fica no tema escuro e no tema claro do site. O azul representa a cor de um cargo: mantém-se quando o estilo não define uma cor própria.',
        ],
        'slug' => [
            'label' => 'Código',
            'help' => 'Preenchido a partir do nome automaticamente. Letras latinas, dígitos e hífenes; no site torna-se a classe .nick-style--code.',
        ],
        'css' => [
            'label' => 'CSS próprio',
            'help' => 'Para quem sabe CSS. Ou declarações simples (color: …; text-shadow: …) ou regras com “&” para o próprio nome: & { … }, &::before { … }, @keyframes, @media. Tudo o resto é descartado. A cor do nome do utilizador é currentColor; altera o preenchimento com -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Tipo de letra',
            'inherit' => 'Predefinição do site',
        ],
        'sort' => [
            'label' => 'Ordem',
            'help' => 'Os números mais baixos aparecem primeiro na lista.',
        ],
        'price' => [
            'label' => 'Preço',
            'help' => '0 = gratuito para todos. Caso contrário, é comprado com saldo ou atribuído por um administrador.',
        ],
        'owners' => [
            'label' => 'Proprietários',
        ],
        'revenue' => [
            'label' => 'Receita',
        ],
        'active' => [
            'label' => 'Ativo',
            'help' => 'Os itens inativos permanecem no catálogo, mas não podem ser equipados.',
        ],
        'status' => [
            'label' => 'Estado',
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
            'pulse' => 'Luminosidade',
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
            'title' => 'Atribuir a um jogador',
            'description' => 'O jogador pode usar “:name” sem o comprar.',
            'submit' => 'Atribuir',
        ],
        'revoke' => [
            'title' => 'Retirar a um jogador',
            'description' => 'O jogador perde “:name”; um item pago que estivesse a usar é removido.',
            'submit' => 'Retirar',
        ],
        'no_user' => 'Escolhe um jogador.',
        'granted' => 'Atribuído: :name.',
        'revoked' => 'Item retirado.',
        'not_owned' => 'O jogador não possui este item.',
    ],
    'missing' => [
        'text' => 'Não há ficheiro para :count destes, por isso os jogadores não veem nada. Descarrega os ficheiros no separador Pacotes.',
        'action' => 'Abrir Pacotes',
    ],
    'ai' => [
        'title' => 'Gerar com IA',
        'hint' => 'Descreve um estilo e a Flute AI sugere variantes',
        'prompt' => 'Estilo que pretendes',
        'placeholder' => 'Por exemplo: violeta néon com brilho',
        'colors' => 'Cores (opcional)',
        'add_color' => 'Cor',
        'remove_color' => 'Remover cor',
        'generate' => 'Gerar',
        'again' => 'Mais variantes',
        'refine' => 'Refinar',
        'refine_placeholder' => 'Por exemplo: torna-o mais claro',
        'busy' => 'A Flute AI está a trabalhar nas variantes…',
        'pick' => 'Escolhe uma variante para preencher os campos abaixo e depois define o preço e o resto como habitualmente.',
        'picked' => 'Variante copiada para o formulário. Revê o CSS e guarda.',
        'halo' => 'Foi adicionado um contorno para que o nome seja legível em ambos os temas.',
        'prompt_required' => 'Descreve o estilo que pretendes.',
        'failed' => 'Não foi possível gerar agora. Tenta novamente daqui a pouco.',
        'nothing_safe' => 'Nenhuma variante passou nas verificações de segurança e legibilidade. Tenta novamente ou reformula o pedido.',
    ],
    'messages' => [
        'nothing_selected' => 'Nada selecionado',
        'created' => 'Adicionado.',
        'updated' => 'Guardado.',
        'deleted' => 'Eliminado.',
        'not_found' => 'Não encontrado.',
        'name_required' => 'É necessário um nome.',
        'image_required' => 'É necessária uma imagem.',
        'image_invalid' => 'Carrega uma imagem ou cola uma ligação para ela.',
        'slug_invalid' => 'Apenas letras latinas, dígitos e hífenes.',
        'slug_taken' => 'Este código já está a ser utilizado.',
        'css_too_long' => 'O CSS é demasiado longo.',
        'css_empty' => 'Não resta nada do CSS após a verificação. Revê os seletores e as propriedades.',
        'look_not_built' => 'O estilo não foi criado. Escolhe novamente o aspeto ou recarrega a página.',
        'font_invalid' => 'Tipo de letra desconhecido.',
    ],
];
