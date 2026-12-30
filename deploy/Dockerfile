# Ombú in production: Drupal on PHP 8.3 + Apache, the code mounted from the
# repos next to this one (compose.yaml). Same PHP as DDEV, plus what
# production needs and DDEV brings: gmp (wallet signatures), apcu, opcache.
FROM php:8.3-apache
# Composer 2.11.4, as in DDEV: from getcomposer.org pinned by checksum, while
# the composer image lacks 2.11.4 (2.11.3 has the script-command advisory).
# 2.8.12 left out config.policy from the content-hash, so every install
# warned that the lock was out of date.
# 21-10-2026: PHP 8.3.36 (CVE-2026-109618/109619, RCE) aún no está en Docker Hub.
# Mientras tanto, session.upload_progress off (mitigación parcial del advisory).
# Al publicarse: `docker compose build --pull` y verificar `php -v` >= 8.3.36.

COPY --from=mlocati/php-extension-installer:2.7.38 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions gd pdo_mysql opcache zip gmp intl bcmath apcu \
 && apt-get update && apt-get install -y --no-install-recommends git unzip curl mariadb-client \
 && rm -rf /var/lib/apt/lists/* \
 && curl -fsSL https://getcomposer.org/download/2.11.4/composer.phar -o /usr/bin/composer \
 && echo "564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de  /usr/bin/composer" | sha256sum -c - \
 && chmod 755 /usr/bin/composer \
 && a2enmod rewrite headers \
 && sed -ri 's#DocumentRoot /var/www/html#DocumentRoot /var/www/html/web#' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/html/web>\n  AllowOverride All\n  Require all granted\n</Directory>\n# The model sellers answer in minutes: Apache must wait for them.\nTimeout 900\n' > /etc/apache2/conf-enabled/ombu.conf \
 && printf 'session.upload_progress.enabled=0\nmemory_limit=512M\nmax_execution_time=900\nupload_max_filesize=32M\npost_max_size=32M\nopcache.memory_consumption=192\nopcache.max_accelerated_files=20000\n' > /usr/local/etc/php/conf.d/ombu.ini

# Access logs in a volume (compose.yaml mounts /var/log/ombu): see
# apache-logs.conf and apache-logs-vhost.conf.
COPY apache-logs.conf /etc/apache2/conf-enabled/ombu-logs.conf
COPY apache-logs-vhost.conf /etc/apache2/ombu-vhost-logs.inc
RUN a2enmod setenvif && mkdir -p /var/log/ombu \
 && sed -ri 's#^(\s*)CustomLog \$\{APACHE_LOG_DIR\}/access.log combined#\1Include /etc/apache2/ombu-vhost-logs.inc#' /etc/apache2/sites-available/000-default.conf \
 && a2disconf other-vhosts-access-log
# Whose X-Forwarded-For and CF-Connecting-IP Apache believes: deploy/.env
# sets both; these defaults match no connection.
ENV OMBU_CADDY_ADDR=127.0.0.2 OMBU_TUNNEL_ADDR=127.0.0.2

# The installer is closed in production (apache-block-install.conf).
COPY apache-block-install.conf /etc/apache2/conf-enabled/ombu-block-install.conf
# Crawlers that combine the market filters get a 429 saying why (apache-market-filters.conf).
COPY apache-market-filters.conf /etc/apache2/conf-enabled/ombu-market-filters.conf

ENV PATH=/var/www/html/vendor/bin:$PATH
WORKDIR /var/www/html
