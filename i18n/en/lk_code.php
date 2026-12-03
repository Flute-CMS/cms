<?php

return [
    'title' => 'Top up with a code: :gateway',
    'desc' => 'Enter the code you bought from the payment provider. The amount credited depends on the code.',
    'desc_shop' => 'Buy a code in the window below, then enter it in the field under it. The amount credited depends on the code.',
    'field' => 'Code',
    'submit' => 'Redeem code',
    'credited' => 'Code accepted, your balance is topped up.',
    'closed' => 'Top-up with codes is not available right now.',
    'too_many' => 'Too many code attempts. Try again in an hour.',
    'bad_format' => 'The code is mistyped: Latin letters, digits, “-” and “_” only.',
    'busy' => 'This code is being checked already. Wait a few seconds.',
    'used' => 'This code has already been credited.',
    'delayed' => 'The code was accepted but the credit did not go through. Contact support, the payment can be found by the code.',
    'config_fee' => 'A code payment method must have no fee: the code sets the whole sum. Remove the fee, then switch it on.',
    'config_currency' => 'Bind the currency :currency to this payment method: code amounts are counted in it. It cannot be switched on without it.',
];
