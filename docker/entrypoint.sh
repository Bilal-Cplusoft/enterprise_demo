#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/www/data /var/www/data/private /var/www/data/sync /opt/drupal/web/sites/default/files

if [ ! -f /var/www/data/portal.sqlite ]; then
  cp /opt/seed/portal.sqlite /var/www/data/portal.sqlite
fi

if [ -d /opt/seed/files ] && [ -z "$(ls -A /opt/drupal/web/sites/default/files 2>/dev/null || true)" ]; then
  cp -a /opt/seed/files/. /opt/drupal/web/sites/default/files/
fi

chown -R www-data:www-data /var/www/data /opt/drupal/web/sites/default/files
chmod 664 /var/www/data/portal.sqlite

exec apache2-foreground
