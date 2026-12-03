<?php

return array (
  'default' => 'local',
  'backup_disk' => 'backups',
  'disks' => 
  array (
    'local' => 
    array (
      'driver' => 'local',
      'root' => 'public',
      'url' => '',
    ),
    'backups' => 
    array (
      'driver' => 'local',
      'root' => 'storage/app/backups',
      'url' => '',
    ),
    'private' => 
    array (
      'driver' => 'local',
      'root' => 'storage/app/private',
      'url' => '',
    ),
    'private_remote' => 
    array (
      'driver' => 's3',
    ),
    's3' => 
    array (
      'driver' => 's3',
      'key' => NULL,
      'secret' => NULL,
      'region' => 'us-east-1',
      'bucket' => NULL,
      'endpoint' => NULL,
      'use_path_style_endpoint' => true,
      'url' => NULL,
    ),
  ),
);
