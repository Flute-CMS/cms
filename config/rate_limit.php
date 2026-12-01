<?php

return array (
  'enabled' => true,
  'policy' => 'fixed_window',
  'limit' => 600,
  'interval' => '1 minute',
  'by' => 'ip',
  'headers' => true,
  'key_prefix' => 'rl:',
  'hash_keys' => true,
  'rate' => 
  array (
    'amount' => 1,
  ),
  'fail_closed' => 
  array (
    'enabled' => true,
    'routes' => 
    array (
      0 => 'login',
      1 => 'register',
      2 => 'forgot-password',
      3 => 'reset/*',
      4 => 'api/lk/handle/*',
      5 => 'payment/*',
      6 => 'api/payments/*',
      7 => 'legal/cookie-consent',
      8 => 'recover-owner',
    ),
    'keys' => 
    array (
      0 => 'login',
      1 => 'register',
      2 => 'password-reset',
      3 => 'payments.webhook',
      4 => 'payment-webhook',
      5 => 'lk_purchase',
      6 => 'owner-recovery',
    ),
  ),
);
