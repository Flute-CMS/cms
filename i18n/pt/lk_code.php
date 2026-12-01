<?php

return [
    'title' => 'Carregar com um código: :gateway',
    'desc' => 'Introduz o código que compraste ao fornecedor de pagamento. O valor creditado depende do código.',
    'desc_shop' => 'Compra um código na janela abaixo e depois introduz-o no campo por baixo. O valor creditado depende do código.',
    'field' => 'Código',
    'submit' => 'Resgatar código',
    'credited' => 'Código aceite, o teu saldo foi carregado.',
    'closed' => 'O carregamento com códigos não está disponível neste momento.',
    'too_many' => 'Demasiadas tentativas de código. Tenta novamente dentro de uma hora.',
    'bad_format' => 'O código está mal escrito: apenas letras latinas, dígitos, “-” e “_”.',
    'busy' => 'Este código já está a ser verificado. Aguarda alguns segundos.',
    'used' => 'Este código já foi creditado.',
    'delayed' => 'O código foi aceite, mas o crédito não foi efetuado. Contacta o suporte; o pagamento pode ser encontrado pelo código.',
    'config_fee' => 'Um método de pagamento por código não pode ter taxa: o código define o valor total. Remove a taxa e depois ativa-o.',
    'config_currency' => 'Associa a moeda :currency a este método de pagamento: os valores dos códigos são contados nela. Não pode ser ativado sem ela.',
];
