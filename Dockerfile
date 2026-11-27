FROM drupal:11-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    sqlite3 \
    unzip \
  && rm -rf /var/lib/apt/lists/*

COPY docker/opcache.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/security.conf /etc/apache2/conf-enabled/zz-security.conf

RUN a2enmod rewrite headers expires

WORKDIR /opt/drupal

RUN composer require --no-interaction --update-no-dev --optimize-autoloader \
    drush/drush \
    drupal/gin \
    drupal/gin_toolbar \
    drupal/pathauto

COPY modules/custom/apex_rfp /opt/drupal/web/modules/custom/apex_rfp
COPY themes/custom/apex_theme /opt/drupal/web/themes/custom/apex_theme
COPY docker/settings.local.php /opt/docker/settings.local.php
COPY docker/seed.php /opt/docker/seed.php
COPY docker/entrypoint.sh /opt/docker/entrypoint.sh

RUN chmod +x /opt/docker/entrypoint.sh \
  && mkdir -p /opt/seed /var/www/data /var/www/data/private /var/www/data/sync \
  && /opt/drupal/vendor/bin/drush site:install standard \
    --yes \
    --db-url=sqlite://localhost//var/www/data/portal.sqlite \
    --site-name="Meridian Digital Hub" \
    --account-name="admin" \
    --account-pass="MeridianAdmin!2026" \
    --account-mail="admin@meridian-hub.local" \
  && /opt/drupal/vendor/bin/drush theme:enable gin apex_theme -y \
  && /opt/drupal/vendor/bin/drush config:set system.theme default apex_theme -y \
  && /opt/drupal/vendor/bin/drush config:set system.theme admin gin -y \
  && /opt/drupal/vendor/bin/drush config:set system.performance css.preprocess 0 -y \
  && /opt/drupal/vendor/bin/drush config:set gin.settings preset_accent_color blue -y \
  && /opt/drupal/vendor/bin/drush config:set gin.settings enable_darkmode "1" -y \
  && /opt/drupal/vendor/bin/drush en -y \
    gin_toolbar \
    pathauto \
    content_moderation \
    workflows \
    jsonapi \
    media \
    media_library \
    layout_builder \
    apex_rfp \
  && /opt/drupal/vendor/bin/drush php:script /opt/docker/seed.php \
  && /opt/drupal/vendor/bin/drush cr \
  && cp /var/www/data/portal.sqlite /opt/seed/portal.sqlite \
  && cp -a /opt/drupal/web/sites/default/files /opt/seed/files \
  && sha256sum /opt/seed/portal.sqlite /opt/drupal/web/themes/custom/apex_theme/css/theme.css /opt/drupal/web/modules/custom/apex_rfp/src/Controller/PortalController.php | sha256sum | awk '{print $1}' > /opt/seed/.seed_id \
  && cp /opt/docker/settings.local.php /opt/drupal/web/sites/default/settings.local.php \
  && printf "\nif (file_exists(\$app_root . '/' . \$site_path . '/settings.local.php')) {\n  include \$app_root . '/' . \$site_path . '/settings.local.php';\n}\n" >> /opt/drupal/web/sites/default/settings.php \
  && rm -rf /var/www/data/* \
  && chown -R www-data:www-data /opt/drupal/web/sites/default /var/www/data

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD curl -fsS http://127.0.0.1/ || exit 1

ENTRYPOINT ["/opt/docker/entrypoint.sh"]
