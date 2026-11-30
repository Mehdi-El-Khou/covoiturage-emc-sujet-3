FROM php:8.2-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev \
    && docker-php-ext-install -j$(nproc) pdo_mysql intl zip opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' \
        > /etc/apache2/conf-available/symfony.conf \
    && a2enconf symfony

WORKDIR /var/www/html

COPY composer.json composer.lock symfony.lock ./
# Dépendances complètes (fixtures de démo nécessaires au premier boot Docker).
RUN composer install --prefer-dist --no-scripts --no-interaction --no-progress

COPY . .
RUN mkdir -p var/cache var/log public/uploads \
    && composer dump-autoload --optimize \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build php bin/console assets:install public --no-interaction || true \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build php bin/console asset-map:compile --no-interaction || true \
    && chown -R www-data:www-data var public/uploads

COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/entrypoint.sh"]
CMD ["apache2-foreground"]
