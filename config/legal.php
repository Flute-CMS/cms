<?php

return array (
  'company' => '',
  'contact_email' => '',
  'rules_url' => '/rules',
  'documents' => 
  array (
    'terms' => 
    array (
      'slug' => 'terms',
      'content' => '',
    ),
    'privacy' => 
    array (
      'slug' => 'privacy',
      'content' => '',
    ),
    'offer' => 
    array (
      'slug' => 'offer',
      'content' => '',
    ),
    'rules' => 
    array (
      'slug' => 'rules',
      'content' => '',
    ),
  ),
  'cookie_consent' => 
  array (
    'enabled' => true,
    'text' => '',
  ),
  'consent' => 
  array (
    'required' => true,
    'documents' => 
    array (
      0 => 'terms',
      1 => 'privacy',
    ),
    'reconfirm' => false,
    'cookie_log_days' => 365,
  ),
);
