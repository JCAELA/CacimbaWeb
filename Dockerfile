FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libjpeg-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_pgsql gd exif \
 && rm -rf /var/lib/apt/lists/*

# Fotos do campo: limites de envio e pasta das fotos (em produção, monte um volume em /data)
RUN printf 'upload_max_filesize=10M\npost_max_size=12M\nmemory_limit=512M\n' > /usr/local/etc/php/conf.d/cacimba.ini \
 && mkdir -p /var/www/uploads && chown www-data:www-data /var/www/uploads

# Startup script created inside the image. It fixes the MPM at every start.
RUN printf '%s\n' \
 '#!/bin/sh' \
 'PORT="${PORT:-8080}"' \
 'echo "Starting Apache on port ${PORT}"' \
 'rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf' \
 'ln -s /etc/apache2/mods-available/mpm_prefork.load /etc/apache2/mods-enabled/mpm_prefork.load' \
 'ln -s /etc/apache2/mods-available/mpm_prefork.conf /etc/apache2/mods-enabled/mpm_prefork.conf' \
 'echo "MPM modules enabled:"; ls /etc/apache2/mods-enabled | grep -i mpm' \
 'echo "MPM LoadModule lines:"; grep -rn "LoadModule mpm" /etc/apache2/ | grep -v "mods-available"' \
 'echo "ServerName localhost" > /etc/apache2/conf-enabled/servername.conf' \
 'echo "Listen ${PORT}" > /etc/apache2/ports.conf' \
 'sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf' \
 'UP="${UPLOAD_DIR:-/var/www/uploads}"; mkdir -p "$UP" && chown -R www-data:www-data "$UP" && echo "Fotos em: $UP" || echo "AVISO: sem acesso a $UP"' \
 'if [ -n "$SESSION_DIR" ]; then mkdir -p "$SESSION_DIR" && chown -R www-data:www-data "$SESSION_DIR"; fi' \
 'apache2ctl configtest' \
 'exec apache2-foreground' \
 > /usr/local/bin/start.sh \
 && chmod +x /usr/local/bin/start.sh

COPY . /var/www/html/

CMD ["/usr/local/bin/start.sh"]
