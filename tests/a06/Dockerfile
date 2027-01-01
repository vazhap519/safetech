FROM composer:2 AS composer
FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev libicu-dev libonig-dev libpng-dev libjpeg-dev libfreetype6-dev libxml2-dev && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install -j2 pdo_pgsql zip intl mbstring gd exif bcmath && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY back/ /app/
COPY tests/a06/worker.php /app/a06-worker.php
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private storage/app/public bootstrap/cache && composer install --no-interaction --prefer-dist --no-progress --no-scripts && php artisan package:discover
ENTRYPOINT ["php", "/app/a06-worker.php"]
