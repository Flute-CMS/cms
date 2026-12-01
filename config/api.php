<?php

return array (
  'idempotency_enabled' => true,
  'idempotency_ttl' => 86400,
  'auth' =>
  array (
    'enabled' => true,
    'allow_register' => true,
    'captcha_exempt' => false,
    'token_prefix' => 'flute_pat_',
    'token_ttl' => 0,
    'session_token_ttl' => 2592000,
    'max_tokens_per_user' => 20,
    'challenge_ttl' => 300,
    'social_code_ttl' => 120,
    'social_return_allowlist' =>
    array (
    ),
  ),
  'oauth' =>
  array (
    'enabled' => true,
    'code_ttl' => 300,
    'access_ttl' => 3600,
    'refresh_ttl' => 2592000,
  ),
  'openapi' =>
  array (
    'enabled' => true,
    'public' => false,
  ),
  'webhooks' =>
  array (
    'enabled' => true,
    'timeout' => 5,
    'max_failures' => 15,
  ),
);
