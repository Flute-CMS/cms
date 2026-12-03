<?php

return array (
  'currency_view' => 'FC',
  'only_modal' => true,
  'step_mode' => true,
  'oferta_view' => true,
  'oferta_url' => '',
  'pay_in_new_window' => false,
  'guest_topup' => true,
  'max_single_amount' => 1000000,
  'quick_amounts' => 
  array (
    0 => 100,
    1 => 300,
    2 => 500,
    3 => 1000,
    4 => 2500,
  ),
  'currency_select' => true,
  'methods_order' => 'site',
  'methods_grouped' => true,
  'invoice_ttl_minutes' => 1440,
  'allow_legacy_payment_callback_lookup' => false,
  'allow_unsigned_amount_fallback' => false,
  'transfer_enabled' => false,
  'transfer_min' => 1,
  'transfer_max' => 0,
  'transfer_daily_limit' => 0,
  'transfer_fee_percent' => 0,
  'chargeback_auto_ban' => false,
  'dispute_debit_on_open' => false,
);
