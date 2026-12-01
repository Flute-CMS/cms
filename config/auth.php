<?php

return array (
  'remember_me' => true,
  'remember_me_duration' => '2592000',
  'reset_password' => false,
  'security_token' => true,
  'only_social' => false,
  'only_modal' => true,
  'modal_image' => 'assets/img/auth-modal.jpg',
  'terms_url' => '',
  'privacy_url' => '',
  'default_role' => '',
  'registration' => 
  array (
    'confirm_email' => false,
    'social_supplement' => false,
  ),
  'validation' => 
  array (
    'login' => 
    array (
      'min_length' => 4,
      'max_length' => 20,
    ),
    'password' => 
    array (
      'min_length' => 8,
      'max_length' => 128,
    ),
    'name' => 
    array (
      'min_length' => 2,
      'max_length' => 30,
    ),
  ),
  'check_ip' => false,
  'captcha' => 
  array (
    'enabled' => 
    array (
      'login' => false,
      'register' => false,
      'password_reset' => false,
    ),
    'type' => 'recaptcha_v2',
    'recaptcha' => 
    array (
      'site_key' => '',
      'secret_key' => '',
    ),
    'hcaptcha' => 
    array (
      'site_key' => '',
      'secret_key' => '',
    ),
    'yandex' => 
    array (
      'client_key' => '',
      'server_key' => '',
    ),
    'recaptcha_v3' => 
    array (
      'site_key' => NULL,
      'secret_key' => NULL,
      'score_threshold' => NULL,
    ),
    'turnstile' => 
    array (
      'site_key' => NULL,
      'secret_key' => NULL,
    ),
  ),
  'two_factor' => 
  array (
    'enabled' => true,
    'force' => false,
    'issuer' => '',
    'window' => 1,
  ),
  'step_up_enabled' => true,
  'elevation_ttl' => 900,
  'elevation_max' => 14400,
  'elevation_moderation_ttl' => 43200,
);
