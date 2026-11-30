FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pgsql \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod ssl \
    && a2ensite default-ssl \
    && sed -i 's|/etc/ssl/certs/ssl-cert-snakeoil.pem|/etc/apache2/certs/server.crt|g' /etc/apache2/sites-available/default-ssl.conf \
    && sed -i 's|/etc/ssl/private/ssl-cert-snakeoil.key|/etc/apache2/certs/server.key|g' /etc/apache2/sites-available/default-ssl.conf

CMD ["sh", "-c", "php /var/www/html/sql/encrypt_existing.php || true; exec apache2-foreground"]
