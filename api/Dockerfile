FROM php:8.4-fpm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev unzip \
    && docker-php-ext-install pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scri>

COPY . .

RUN composer dump-autoload --optimize --no-interaction

RUN mkdir -p storage/framework/cache storage/framework/sessions storage/fra>
    && chmod -R ug+rw storage bootstrap/cache

EXPOSE 8000