<?php

return [
    'title' => 'Recarregar com um código: :gateway',
    'desc' => 'Insira o código que você comprou do provedor de pagamento. O valor creditado depende do código.',
    'desc_shop' => 'Compre um código na janela abaixo e depois insira-o no campo correspondente. O valor creditado depende do código.',
    'field' => 'Código',
    'submit' => 'Resgatar código',
    'credited' => 'Código aceito, seu saldo foi recarregado.',
    'closed' => 'A recarga com códigos não está disponível no momento.',
    'too_many' => 'Muitas tentativas de código. Tente novamente em uma hora.',
    'bad_format' => 'O código está incorreto: use apenas letras latinas, dígitos, “-” e “_”.',
    'busy' => 'Este código já está sendo verificado. Aguarde alguns segundos.',
    'used' => 'Este código já foi creditado.',
    'delayed' => 'O código foi aceito, mas o crédito não foi concluído. Entre em contato com o suporte; o pagamento pode ser localizado pelo código.',
    'config_fee' => 'Um método de pagamento por código não pode ter taxa: o código define o valor total. Remova a taxa e depois ative-o.',
    'config_currency' => 'Vincule a moeda :currency a este método de pagamento: os valores dos códigos são contados nela. Não é possível ativá-lo sem isso.',
];
