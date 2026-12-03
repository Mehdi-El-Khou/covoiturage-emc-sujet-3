FROM php:8.2-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev \
    && docker-php-ext-install -j$(nproc) pdo_mysql intl zip opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Apache tourne sans privilèges : port 8080 (un port < 1024 exige root) et dossiers d'exécution accessibles à www-data.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -ri -e 's!^Listen 80$!Listen 8080!' /etc/apache2/ports.conf \
    && sed -ri -e 's!<VirtualHost \*:80>!<VirtualHost *:8080>!' /etc/apache2/sites-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' \
        > /etc/apache2/conf-available/symfony.conf \
    && a2enconf symfony \
    && mkdir -p /var/run/apache2 /var/lock/apache2 /var/log/apache2 \
    && chown -R www-data:www-data /var/run/apache2 /var/lock/apache2 /var/log/apache2

WORKDIR /var/www/html

COPY composer.json composer.lock symfony.lock ./
# Dépendances complètes (fixtures de démo nécessaires au premier boot Docker).
RUN composer install --prefer-dist --no-scripts --no-interaction --no-progress

# Uniquement ce dont l'application a besoin (aucune copie récursive de la racine du projet).
# Fichiers d'environnement versionnés, nommés un par un (les vrais secrets arrivent par compose.yaml).
COPY .env.example ./.env
COPY .env.dev ./.env.dev
COPY .env.test ./.env.test
COPY importmap.php phpunit.dist.xml ./
COPY bin ./bin
COPY config ./config
COPY migrations ./migrations
COPY public ./public
COPY src ./src
COPY templates ./templates
COPY translations ./translations
COPY assets ./assets
COPY tests ./tests
RUN mkdir -p var/cache var/log public/uploads ml/data \
    && composer dump-autoload --optimize \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build php bin/console assets:install public --no-interaction || true \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build php bin/console asset-map:compile --no-interaction || true \
    && chown -R www-data:www-data var public/uploads ml/data \
    && rm -rf /tmp/covoiturage-emc

COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

USER www-data

EXPOSE 8080
ENTRYPOINT ["/entrypoint.sh"]
CMD ["apache2-foreground"]
