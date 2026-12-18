FROM php:8.4-fpm-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libzip-dev \
    && docker-php-ext-install \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

FROM php-base AS php-node

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:24-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

FROM php-node AS dev

COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/php/entrypoint.dev.sh /usr/local/bin/entrypoint
COPY docker/node/dev.sh /usr/local/bin/vite-dev

RUN chmod +x /usr/local/bin/entrypoint /usr/local/bin/vite-dev

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

FROM php-node AS build

COPY composer.json composer.lock package.json package-lock.json ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
# Wayfinder (vite plugin) во время сборки вызывает `php artisan`, которому нужен
# бутстрап Laravel с APP_KEY. В build-стадии нет .env, поэтому создаём временный
# из примера и генерируем ключ; в финальный образ .env не копируется.
RUN cp .env.example .env \
    && mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan key:generate --force \
    && npm ci \
    && npm run build \
    && rm -f .env \
    && rm -rf node_modules

FROM php-base AS prod

COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/php/entrypoint.prod.sh /usr/local/bin/entrypoint

COPY --from=build /var/www/html/app ./app
COPY --from=build /var/www/html/bootstrap ./bootstrap
COPY --from=build /var/www/html/config ./config
COPY --from=build /var/www/html/database ./database
COPY --from=build /var/www/html/lang ./lang
COPY --from=build /var/www/html/public ./public
COPY --from=build /var/www/html/resources ./resources
COPY --from=build /var/www/html/routes ./routes
COPY --from=build /var/www/html/vendor ./vendor
COPY --from=build /var/www/html/artisan ./artisan
COPY --from=build /var/www/html/composer.json ./composer.json
COPY --from=build /var/www/html/composer.lock ./composer.lock

RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.30-alpine AS nginx

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/html/public /var/www/html/public
