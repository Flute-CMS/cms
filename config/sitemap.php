<?php

return array (
  'cache_ttl' => 3600,
  'max_urls' => 50000,
  'defaults' => 
  array (
    'changefreq' => 'weekly',
    'priority' => 0.5,
  ),
  'exclude_prefixes' => 
  array (
    0 => '/admin',
    1 => '/api',
    2 => '/auth',
    3 => '/login',
    4 => '/logout',
    5 => '/register',
    6 => '/profile',
    7 => '/lk',
    8 => '/health',
    9 => '/preview',
    10 => '/_',
    11 => '/installer',
    12 => '/install',
    13 => '/metrics',
    14 => '/live',
    15 => '/offline',
    16 => '/wire',
    17 => '/sidebar',
    18 => '/social/supplement',
    19 => '/ik',
    20 => '/sitemap.xml',
    21 => '/robots.txt',
    22 => '/home',
    23 => '/visitor',
  ),
  'exclude_paths' => 
  array (
  ),
  'robots_extra' => '',
  'robots' => 
  array (
    0 => 'User-agent: *',
    1 => 'Disallow: /admin',
    2 => 'Disallow: /api',
    3 => 'Allow: /',
  ),
);
