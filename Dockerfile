# Image de l'application web : PHP 8.3 + Apache
FROM php:8.3-apache

# Extensions PHP nécessaires : PDO MySQL (MariaDB) et zip (Composer)
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

# Modules Apache : réécriture d'URL et en-têtes de sécurité
RUN a2enmod rewrite headers

# Composer (gestionnaire de dépendances PHP), copié depuis l'image officielle
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configuration PHP et Apache du projet
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/apache/vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

WORKDIR /var/www/html

ENTRYPOINT ["app-entrypoint"]
CMD ["apache2-foreground"]
