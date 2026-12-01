<?php

return array (
  'http' => 
  array (
    'connect_timeout' => 2.0,
    'timeout' => 5.0,
    'services' => 
    array (
      'steam' => 
      array (
        'connect_timeout' => 3.0,
        'timeout' => 10.0,
        'rate' => 
        array (
          'limit' => 90000,
          'per' => 86400,
        ),
        'per_ip' => 
        array (
          'limit' => 30,
          'per' => 60,
        ),
        'concurrency' => 4,
        'proxy' => NULL,
      ),
      'steam_community' => 
      array (
        'connect_timeout' => 3.0,
        'timeout' => 10.0,
        'rate' => 
        array (
          'limit' => 200,
          'per' => 300,
        ),
        'per_ip' => 
        array (
          'limit' => 5,
          'per' => 60,
        ),
        'concurrency' => 1,
        'proxy' => NULL,
      ),
      'discord_webhook' => 
      array (
        'connect_timeout' => 1.0,
        'timeout' => 2.0,
      ),
      'discord_bot' => 
      array (
        'connect_timeout' => 1.0,
        'timeout' => 2.0,
      ),
      'captcha' => 
      array (
        'connect_timeout' => 2.0,
        'timeout' => 3.0,
      ),
      'marketplace' => 
      array (
        'connect_timeout' => 5.0,
        'timeout' => 10.0,
      ),
      'anthropic' => 
      array (
        'connect_timeout' => 5.0,
        'timeout' => 60.0,
      ),
      'payments' => 
      array (
        'connect_timeout' => 3.0,
        'timeout' => 10.0,
      ),
      'platform' => 
      array (
        'connect_timeout' => 5.0,
        'timeout' => 20.0,
      ),
      'platform_upload' => 
      array (
        'connect_timeout' => 5.0,
        'timeout' => 120.0,
      ),
      'platform_files' => 
      array (
        'connect_timeout' => 2.0,
        'timeout' => 60.0,
      ),
      'webpush' => 
      array (
        'connect_timeout' => 2.0,
        'timeout' => 5.0,
      ),
      'luckperms_rest' => 
      array (
        'connect_timeout' => 3.0,
        'timeout' => 8.0,
      ),
    ),
  ),
  'breaker' => 
  array (
    'failure_threshold' => 5,
    'cooldown_seconds' => 60,
    'services' => 
    array (
      'platform' => 
      array (
        'failure_threshold' => 5,
        'cooldown_seconds' => 300,
      ),
      'platform_files' => 
      array (
        'failure_threshold' => 1,
        'cooldown_seconds' => 300,
      ),
    ),
  ),
);
