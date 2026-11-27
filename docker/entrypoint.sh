#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/www/data /var/www/data/private /var/www/data/sync /opt/drupal/web/sites/default/files

SEED_ID=$(cat /opt/seed/.seed_id 2>/dev/null || echo "none")
DATA_ID=$(cat /var/www/data/.seed_id 2>/dev/null || echo "empty")

if [ ! -f /var/www/data/portal.sqlite ] || [ "${SEED_ID}" != "${DATA_ID}" ]; then
  cp /opt/seed/portal.sqlite /var/www/data/portal.sqlite
  cp -a /opt/seed/files/. /opt/drupal/web/sites/default/files/
  echo "${SEED_ID}" > /var/www/data/.seed_id
fi

chown -R www-data:www-data /var/www/data /opt/drupal/web/sites/default/files
chmod 664 /var/www/data/portal.sqlite

exec apache2-foreground
