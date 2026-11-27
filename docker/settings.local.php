<?php

$databases['default']['default'] = [
  'database' => '/var/www/data/portal.sqlite',
  'prefix' => '',
  'namespace' => 'Drupal\\sqlite\\Driver\\Database\\sqlite',
  'driver' => 'sqlite',
  'autoload' => 'core/modules/sqlite/src/Driver/Database/sqlite/',
];

$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: 'apex-enterprise-rfp-portal-2026-salt-9f8d7c6b';
$settings['file_public_path'] = 'sites/default/files';
$settings['file_private_path'] = '/var/www/data/private';
$settings['config_sync_directory'] = '/var/www/data/sync';
$settings['trusted_host_patterns'] = ['.*'];
