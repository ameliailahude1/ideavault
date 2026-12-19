FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql opcache \
    && a2enmod headers rewrite \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

COPY src/ /var/www/html/

HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=3 \
  CMD php -r "exit(@file_get_contents('http://127.0.0.1/api.php?action=health') ? 0 : 1);"
