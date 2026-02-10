FROM php:8.4-cli

RUN apt-get update && apt-get install -y git unzip libpq-dev && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install pdo pdo_pgsql

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-interaction --no-progress

COPY . .

EXPOSE 8000
CMD ["sh", "-lc", "php bin/console app:seed --no-interaction; php -S 0.0.0.0:8000 -t public"]
